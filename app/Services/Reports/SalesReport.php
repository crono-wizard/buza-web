<?php

namespace App\Services\Reports;

use App\Enums\CashMovementType;
use App\Enums\SaleLineKind;
use App\Models\CashMovement;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * REP-01 / REP-02: revenue per business day and the metrics of a period, for
 * one branch or all of them: orders, ice creams, other pieces (P-42) and
 * standalone toppings (P-47) apart,
 * pieces per category, average per order (net ÷ orders) and per ice cream
 * (net of the ice cream lines ÷ ice creams, as the legacy dashboard). Only completed sales add up;
 * amounts are summed by the database as DECIMAL and read as strings into Money.
 */
class SalesReport
{
    /**
     * @return array{days: list<array{date: CarbonImmutable, sales: int, total: Money}>, metrics: array<string, Money|int>, max: Money, categories: list<array{name: string, pieces: int, total: Money}>}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, bool $includeLegacy = true): array
    {
        $sales = fn (): Builder => CompletedSales::query($from, $to, $branchId, $includeLegacy);

        $byDay = $sales()
            ->selectRaw('business_date, COUNT(*) AS sales, SUM(total) AS total')
            ->groupBy('business_date')
            ->get()
            ->keyBy(fn (Sale $row) => $row->business_date->toDateString());

        $days = [];
        $max = Money::zero();

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $row = $byDay->get($date->toDateString());
            $total = Money::of($row->total ?? '0');
            $max = $total->compare($max) > 0 ? $total : $max;
            $days[] = ['date' => CarbonImmutable::instance($date), 'sales' => (int) ($row->sales ?? 0), 'total' => $total];
        }

        $totals = $sales()->selectRaw(
            'COUNT(*) AS sales, COALESCE(SUM(items_count), 0) AS items, COALESCE(SUM(subtotal), 0) AS gross, COALESCE(SUM(discount_total), 0) AS discounts,
             COALESCE(SUM(total), 0) AS net, COALESCE(SUM(cash_amount), 0) AS cash, COALESCE(SUM(card_amount), 0) AS card,
             COALESCE(SUM(is_manual), 0) AS manual'
        )->toBase()->first();

        $lines = SaleItem::whereIn('sale_id', $sales()->select('id'))->selectRaw(
            'COALESCE(SUM(extras_total), 0) AS extras,
             COALESCE(SUM(CASE WHEN kind = ? THEN total END), 0) AS ice_cream_net,
             COALESCE(SUM(CASE WHEN kind = ? THEN quantity ELSE 0 END), 0) AS other_items,
             COALESCE(SUM(CASE WHEN kind = ? THEN quantity ELSE 0 END), 0) AS topping_items',
            [SaleLineKind::IceCream->value, SaleLineKind::Fixed->value, SaleLineKind::Topping->value],
        )->toBase()->first();

        $categories = SaleItem::whereIn('sale_id', $sales()->select('id'))
            ->selectRaw('category_name AS name, SUM(quantity) AS pieces, SUM(total) AS total')
            ->groupBy('category_name')
            ->orderByDesc('pieces')->orderBy('name')
            ->toBase()->get()
            ->map(fn ($row) => ['name' => (string) $row->name, 'pieces' => (int) $row->pieces, 'total' => Money::of($row->total)])
            ->all();

        $movements = CashMovement::query()
            ->join('cash_sessions', 'cash_sessions.id', '=', 'cash_movements.cash_session_id')
            ->whereBetween('cash_sessions.business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn ($query) => $query->where('cash_movements.branch_id', $branchId))
            ->selectRaw('cash_movements.type, SUM(cash_movements.amount) AS total')
            ->groupBy('cash_movements.type')
            ->pluck('total', 'type');

        $net = Money::of($totals->net);
        $count = (int) $totals->sales;
        $items = (int) $totals->items;

        return [
            'days' => $days,
            'max' => $max,
            'categories' => $categories,
            'metrics' => [
                'sales' => $count,
                'items' => $items,
                'other_items' => (int) $lines->other_items,
                'topping_items' => (int) $lines->topping_items,
                'gross' => Money::of($totals->gross),
                'discounts' => Money::of($totals->discounts),
                'net' => $net,
                'average' => $count === 0 ? Money::zero() : $net->dividedBy($count),
                'average_item' => $items === 0 ? Money::zero() : Money::of($lines->ice_cream_net)->dividedBy($items),
                'extras' => Money::of($lines->extras),
                'cash' => Money::of($totals->cash),
                'card' => Money::of($totals->card),
                'withdrawals' => Money::of($movements[CashMovementType::Withdrawal->value] ?? '0'),
                'expenses' => Money::of($movements[CashMovementType::Expense->value] ?? '0'),
                'manual' => (int) $totals->manual,
            ],
        ];
    }
}
