<?php

namespace App\Services\CashSessions;

use App\Data\CashTotals;
use App\Enums\CashMovementType;
use App\Enums\DiscountType;
use App\Enums\ToppingKind;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemTopping;
use App\Services\Pricing\Money;
use Illuminate\Support\Collection;

/**
 * Totals and breakdown of a session from its sales and movements (CAJ-04,
 * CAJ-05, CAJ-06): the live corte, the closing and every adjustment use it.
 * "Helados" counts ice creams only; fixed-price pieces are in the breakdown
 * by category (P-42); standalone toppings are counted apart ("standalone",
 * P-47), not as ice creams nor products. Voided sales do not add up; they are listed, marked "after close" when the
 * session is closed and they are not in its original corte.
 * expected cash = opening float + cash sold − withdrawals − expenses.
 */
class CashSessionSummaryBuilder
{
    public function build(CashSession $session, ?Money $countedCash = null): CashTotals
    {
        $voidedAtClose = $session->isOpen() ? null : array_column($session->summary['voided'] ?? [], 'folio');
        $sales = $session->sales()->with(['items.toppings', 'voidedBy'])->orderBy('id')->get();
        $completed = $sales->reject->isVoided();
        $items = $completed->flatMap->items;
        $iceCreams = $items->filter->isIceCream();
        $standalone = $items->filter->isTopping();
        $movements = $session->movements()->with('user')->orderBy('id')->get();

        $sum = fn (Collection $rows, string $column) => $rows->reduce(fn (Money $total, $row) => $total->plus(Money::of($row->{$column})), Money::zero());

        $cash = $sum($completed, 'cash_amount');
        $withdrawals = $sum($movements->where('type', CashMovementType::Withdrawal), 'amount');
        $expenses = $sum($movements->where('type', CashMovementType::Expense), 'amount');
        $expected = Money::of($session->opening_float)->plus($cash)->minus($withdrawals)->minus($expenses);

        return new CashTotals(
            counts: [
                'sales_count' => $completed->count(),
                'items_count' => $iceCreams->count(),
                'voided_count' => $sales->count() - $completed->count(),
                'manual_sales_count' => $completed->where('is_manual', true)->count(),
            ],
            money: [
                'gross_total' => $sum($completed, 'subtotal'),
                'discount_total' => $sum($completed, 'discount_total'),
                'net_total' => $sum($completed, 'total'),
                'extras_total' => $sum($items, 'extras_total'),
                'cash_total' => $cash,
                'card_total' => $sum($completed, 'card_amount'),
                'withdrawals_total' => $withdrawals,
                'expenses_total' => $expenses,
                'expected_cash' => $expected,
            ],
            countedCash: $countedCash,
            cashDifference: $countedCash?->minus($expected),
            summary: [
                // P-42: pieces per category (Helados and the fixed-price ones); sizes and modes are ice cream only.
                'categories' => $this->groupItems($items, fn (SaleItem $item) => $item->category_name),
                'products' => $this->groupItems($items->reject->isTopping(), fn (SaleItem $item) => $item->product_name),
                'standalone' => [
                    'count' => $standalone->sum('quantity'),
                    'total' => $sum($standalone, 'total')->toDecimal(),
                ],
                'sizes' => $this->groupItems($iceCreams, fn (SaleItem $item) => $item->size_name),
                'modes' => $this->groupItems($iceCreams, fn (SaleItem $item) => $item->topping_mode->label()),
                'toppings' => $this->toppings($items),
                'discounts' => $this->discounts($completed),
                'movements' => $movements->map(fn (CashMovement $movement) => [
                    'type' => $movement->type->label(),
                    'amount' => $movement->amount,
                    'reason' => $movement->reason,
                    'user' => $movement->user->name,
                    'at' => $movement->moved_at->format('H:i'),
                ])->values()->all(),
                'voided' => $sales->filter->isVoided()->map(fn (Sale $sale) => [
                    'folio' => $sale->folio,
                    'total' => $sale->total,
                    'reason' => $sale->void_reason,
                    'by' => $sale->voidedBy?->name,
                    'at' => $sale->voided_at->format('d/m/Y H:i'),
                    'after_close' => $voidedAtClose !== null && ! in_array($sale->folio, $voidedAtClose, true),
                ])->values()->all(),
            ],
        );
    }

    /**
     * @param  Collection<int, SaleItem>  $items
     * @return list<array{name: string, count: int, total: string}>
     */
    private function groupItems(Collection $items, callable $key): array
    {
        return $items->groupBy($key)
            ->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'count' => $group->sum('quantity'),
                'total' => $group->reduce(fn (Money $total, SaleItem $item) => $total->plus(Money::of($item->total)), Money::zero())->toDecimal(),
            ])
            ->sortByDesc('count')->values()->all();
    }

    /**
     * @param  Collection<int, SaleItem>  $items
     *                                            P-47: a standalone topping counts the quantity of its line.
     * @return list<array{name: string, included: int, extra: int, standalone: int, extras_total: string, standalone_total: string}>
     */
    private function toppings(Collection $items): array
    {
        $quantities = $items->pluck('quantity', 'id');

        return $items->flatMap->toppings
            ->groupBy('topping_name')
            ->map(function (Collection $group, string $name) use ($quantities) {
                $extras = $group->where('kind', ToppingKind::Extra);
                $standalone = $group->where('kind', ToppingKind::Standalone);
                $amount = fn (Collection $rows, bool $byQuantity) => $rows->reduce(
                    fn (Money $total, SaleItemTopping $topping) => $total->plus(Money::of($topping->unit_price)->times($byQuantity ? $quantities[$topping->sale_item_id] : 1)),
                    Money::zero(),
                )->toDecimal();

                return [
                    'name' => $name,
                    'included' => $group->where('kind', ToppingKind::Included)->count(),
                    'extra' => $extras->count(),
                    'standalone' => (int) $standalone->sum(fn (SaleItemTopping $topping) => $quantities[$topping->sale_item_id]),
                    'extras_total' => $amount($extras, false),
                    'standalone_total' => $amount($standalone, true),
                ];
            })
            ->sortByDesc(fn (array $row) => $row['included'] + $row['extra'] + $row['standalone'])->values()->all();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return list<array{type: string, reason: string, count: int, total: string}>
     */
    private function discounts(Collection $sales): array
    {
        return $sales->where('discount_type', '!=', DiscountType::None)
            ->groupBy(fn (Sale $sale) => $sale->discount_type->value.'|'.$sale->discount_reason)
            ->map(fn (Collection $group) => [
                'type' => $group->first()->discount_type->label(),
                'reason' => (string) $group->first()->discount_reason,
                'count' => $group->count(),
                'total' => $group->reduce(fn (Money $total, Sale $sale) => $total->plus(Money::of($sale->discount_total)), Money::zero())->toDecimal(),
            ])
            ->values()->all();
    }
}
