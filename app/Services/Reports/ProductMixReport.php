<?php

namespace App\Services\Reports;

use App\Enums\SaleLineKind;
use App\Enums\ToppingKind;
use App\Enums\ToppingMode;
use App\Models\SaleItem;
use App\Models\SaleItemTopping;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * REP-03: what sells. Pieces per product category (P-42: ice creams,
 * fixed-price pieces and, as "Toppings sueltos", standalone toppings, share of
 * all pieces), per product (ice creams and fixed-price pieces only, share of
 * those), ice creams by size and topping mode (share of the ice creams), net
 * of the lines, top toppings and the breakdown per topping category (times
 * included, times extra, standalone pieces by the quantity of their line
 * (P-47) and the revenue of extras and standalone). Completed sales
 * only; grouped by the names frozen in the sale, like the corte. Summed by the
 * database, so a year does not load into memory.
 */
class ProductMixReport
{
    /**
     * @return array{items: int, pieces: int, product_categories: list<array>, products: list<array>, sizes: list<array>, modes: list<array>, toppings: list<array>, categories: list<array>}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, bool $includeLegacy = true): array
    {
        $saleIds = CompletedSales::query($from, $to, $branchId, $includeLegacy)->select('sales.id');
        $pieces = (int) SaleItem::whereIn('sale_id', $saleIds)->sum('quantity');
        $items = (int) SaleItem::whereIn('sale_id', $saleIds)->where('kind', SaleLineKind::IceCream)->sum('quantity');
        $productPieces = (int) SaleItem::whereIn('sale_id', $saleIds)->where('kind', '<>', SaleLineKind::Topping)->sum('quantity');

        return [
            'items' => $items,
            'pieces' => $pieces,
            'product_categories' => $this->distribution($saleIds, 'category_name', $pieces),
            'products' => $this->distribution($saleIds, 'product_name', $productPieces, withCategory: true, exceptToppings: true),
            'sizes' => $this->distribution($saleIds, 'size_name', $items, iceCreamOnly: true),
            'modes' => array_map(
                fn (array $row) => [...$row, 'name' => ToppingMode::from($row['name'])->label()],
                $this->distribution($saleIds, 'topping_mode', $items, iceCreamOnly: true),
            ),
            'toppings' => $this->toppings($saleIds, 'sale_item_toppings.topping_name'),
            'categories' => $this->toppings($saleIds, 'topping_categories.name'),
        ];
    }

    /**
     * Pieces (sum of quantities), share of $items and net of the lines.
     *
     * @return list<array{name: string, category?: string, count: int, percent: int, total: Money}>
     */
    private function distribution(Builder $saleIds, string $column, int $items, bool $iceCreamOnly = false, bool $withCategory = false, bool $exceptToppings = false): array
    {
        $groups = $withCategory ? ['category_name', $column] : [$column];

        return SaleItem::whereIn('sale_id', $saleIds)
            ->when($iceCreamOnly, fn ($query) => $query->where('kind', SaleLineKind::IceCream))
            ->when($exceptToppings, fn ($query) => $query->where('kind', '<>', SaleLineKind::Topping))
            ->selectRaw("{$column} AS name, SUM(quantity) AS count, SUM(total) AS total".($withCategory ? ', category_name AS category' : ''))
            ->groupBy($groups)
            ->orderByDesc('count')->orderBy('name')
            ->toBase()->get()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                ...($withCategory ? ['category' => (string) $row->category] : []),
                'count' => (int) $row->count,
                'percent' => $items === 0 ? 0 : (int) round($row->count * 100 / $items),
                'total' => Money::of($row->total),
            ])->all();
    }

    /**
     * Per topping or per category: times included, times extra, extras revenue.
     *
     * @return list<array{name: string, included: int, extra: int, standalone: int, total: int, extras_total: Money, standalone_total: Money}>
     */
    private function toppings(Builder $saleIds, string $nameColumn): array
    {
        return SaleItemTopping::query()
            ->join('sale_items', 'sale_items.id', '=', 'sale_item_toppings.sale_item_id')
            ->join('topping_categories', 'topping_categories.id', '=', 'sale_item_toppings.topping_category_id')
            ->whereIn('sale_items.sale_id', $saleIds)
            ->selectRaw(
                "{$nameColumn} AS name,
                 SUM(CASE WHEN sale_item_toppings.kind = ? THEN 1 ELSE 0 END) AS included,
                 SUM(CASE WHEN sale_item_toppings.kind = ? THEN 1 ELSE 0 END) AS extra,
                 SUM(CASE WHEN sale_item_toppings.kind = ? THEN sale_items.quantity ELSE 0 END) AS standalone,
                 COALESCE(SUM(CASE WHEN sale_item_toppings.kind = ? THEN sale_item_toppings.unit_price END), 0) AS extras_total,
                 COALESCE(SUM(CASE WHEN sale_item_toppings.kind = ? THEN sale_item_toppings.unit_price * sale_items.quantity END), 0) AS standalone_total",
                [ToppingKind::Included->value, ToppingKind::Extra->value, ToppingKind::Standalone->value, ToppingKind::Extra->value, ToppingKind::Standalone->value],
            )
            ->groupBy($nameColumn)
            ->orderByRaw('SUM(CASE WHEN sale_item_toppings.kind = ? THEN sale_items.quantity ELSE 1 END) DESC', [ToppingKind::Standalone->value])->orderBy('name')
            ->toBase()->get()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                'included' => (int) $row->included,
                'extra' => (int) $row->extra,
                'standalone' => (int) $row->standalone,
                'total' => (int) $row->included + (int) $row->extra + (int) $row->standalone,
                'extras_total' => Money::of($row->extras_total),
                'standalone_total' => Money::of($row->standalone_total),
            ])->all();
    }
}
