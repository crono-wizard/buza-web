<?php

namespace App\Services\Reports;

use App\Enums\SaleLineKind;
use App\Enums\ToppingKind;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemTopping;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Generator;

/**
 * REP-07: CSV of completed sales (legacy ones marked, and left out when the
 * REP-06 filter says so) (one row per sale, its lines in one column;
 * ice creams in "Helados", fixed-price pieces in "Otras piezas", P-42) or of the summary per day. UTF-8 with BOM so Excel reads accents;
 * comma separator, decimal point. Sales are walked by id in chunks (lazy), so
 * a year of sales never sits in memory. Text cells that a spreadsheet would
 * read as a formula (= + - @, tab, carriage return) get a leading quote;
 * numeric cells are never touched.
 */
class SalesCsvExporter
{
    public const TYPES = ['ventas' => 'Ventas detalladas', 'dias' => 'Resumen por día'];

    private const BOM = "\xEF\xBB\xBF";

    private const FORMULA = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Writes the CSV to the given stream (php://output in the response).
     *
     * @param  resource  $handle
     */
    public function write($handle, string $type, CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, bool $includeLegacy = true): void
    {
        fwrite($handle, self::BOM);

        $rows = $type === 'dias' ? $this->days($from, $to, $branchId, $includeLegacy) : $this->sales($from, $to, $branchId, $includeLegacy);

        foreach ($rows as $row) {
            fputcsv($handle, $row, ',', '"', '');
        }
    }

    public function filename(string $type, CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null): string
    {
        $branch = $branchId === null ? 'todas' : (string) Branch::whereKey($branchId)->value('code');

        return sprintf('%s-%s-%s-a-%s.csv', $type, mb_strtolower($branch), $from->toDateString(), $to->toDateString());
    }

    /** A text cell, made safe from spreadsheet formulas. */
    public static function text(?string $value): string
    {
        $value ??= '';

        return $value !== '' && in_array($value[0], self::FORMULA, true) ? "'".$value : $value;
    }

    /**
     * @return Generator<int, list<string|int>>
     */
    private function sales(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId, bool $includeLegacy): Generator
    {
        yield ['Fecha', 'Hora', 'Sucursal', 'Folio', 'Atendió', 'Helados', 'Otras piezas', 'Toppings sueltos', 'Detalle', 'Subtotal', 'Descuento',
            'Tipo de descuento', 'Motivo del descuento', 'Total', 'Pago', 'Efectivo', 'Tarjeta', 'Manual', 'Legacy'];

        $sales = CompletedSales::query($from, $to, $branchId, $includeLegacy)
            ->with(['branch:id,name', 'user:id,name', 'items.toppings.category'])
            ->lazyById(500, 'sales.id', 'id');

        foreach ($sales as $sale) {
            /** @var Sale $sale */
            yield [
                $sale->business_date->toDateString(),
                $sale->sold_at->format('H:i'),
                self::text($sale->branch->name),
                self::text($sale->folio),
                self::text($sale->user->name),
                $sale->items_count,
                (int) $sale->items->filter->isFixed()->sum('quantity'),
                (int) $sale->items->filter->isTopping()->sum('quantity'),
                self::text($sale->items->map(fn (SaleItem $item) => $this->describe($item))->implode(' | ')),
                Money::of($sale->subtotal)->toDecimal(),
                Money::of($sale->discount_total)->toDecimal(),
                self::text($sale->discount_type->label()),
                self::text($sale->discount_reason),
                Money::of($sale->total)->toDecimal(),
                self::text($sale->payment_method->label()),
                Money::of($sale->cash_amount)->toDecimal(),
                Money::of($sale->card_amount)->toDecimal(),
                $sale->is_manual ? 'Sí' : 'No',
                $sale->is_legacy ? 'Sí' : 'No',
            ];
        }
    }

    /** "Clásico Mediano Mixto: Nuez, Fresa; extra: Chocolate", "2 x Brownie" or "2 x Kiwi (extra endulzado)" (P-47). */
    private function describe(SaleItem $item): string
    {
        if ($item->isFixed()) {
            return "{$item->quantity} x {$item->product_name}";
        }

        if ($item->isTopping()) {
            return "{$item->quantity} x {$item->standaloneLabel()}";
        }

        $names = fn (ToppingKind $kind) => $item->toppings->where('kind', $kind)->map(fn (SaleItemTopping $t) => $t->topping_name)->implode(', ');
        $text = "{$item->product_name} {$item->size_name} {$item->topping_mode->label()}";
        $included = $names(ToppingKind::Included);
        $extras = $names(ToppingKind::Extra);

        if ($included !== '') {
            $text .= ": {$included}";
        }

        if ($extras !== '') {
            $text .= ($included === '' ? ': ' : '; ')."extra: {$extras}";
        }

        return $text;
    }

    /**
     * Every day of the period, also days without sales.
     *
     * @return Generator<int, list<string|int>>
     */
    private function days(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId, bool $includeLegacy): Generator
    {
        yield ['Fecha', 'Sucursal', 'Órdenes', 'Helados', 'Otras piezas', 'Toppings sueltos', 'Bruto', 'Descuentos', 'Neto', 'Efectivo', 'Tarjeta', 'Extras', 'Órdenes legacy'];

        $branch = $branchId === null ? 'Todas' : (string) Branch::whereKey($branchId)->value('name');

        $totals = CompletedSales::query($from, $to, $branchId, $includeLegacy)
            ->selectRaw('business_date, COUNT(*) AS sales, SUM(is_legacy) AS legacy, SUM(items_count) AS items, SUM(subtotal) AS gross, SUM(discount_total) AS discounts,
                SUM(total) AS net, SUM(cash_amount) AS cash, SUM(card_amount) AS card')
            ->groupBy('business_date')
            ->toBase()->get()
            ->keyBy(fn ($row) => substr((string) $row->business_date, 0, 10));

        $extras = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.id', CompletedSales::query($from, $to, $branchId, $includeLegacy)->select('sales.id'))
            ->selectRaw('sales.business_date AS business_date, SUM(sale_items.extras_total) AS extras,
                SUM(CASE WHEN sale_items.kind = ? THEN sale_items.quantity ELSE 0 END) AS other,
                SUM(CASE WHEN sale_items.kind = ? THEN sale_items.quantity ELSE 0 END) AS toppings', [SaleLineKind::Fixed->value, SaleLineKind::Topping->value])
            ->groupBy('sales.business_date')
            ->toBase()->get()
            ->keyBy(fn ($row) => substr((string) $row->business_date, 0, 10));

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $key = $date->toDateString();
            $row = $totals->get($key);

            yield [
                $key,
                self::text($branch),
                (int) ($row->sales ?? 0),
                (int) ($row->items ?? 0),
                (int) ($extras->get($key)->other ?? 0),
                (int) ($extras->get($key)->toppings ?? 0),
                Money::of($row->gross ?? '0')->toDecimal(),
                Money::of($row->discounts ?? '0')->toDecimal(),
                Money::of($row->net ?? '0')->toDecimal(),
                Money::of($row->cash ?? '0')->toDecimal(),
                Money::of($row->card ?? '0')->toDecimal(),
                Money::of($extras->get($key)->extras ?? '0')->toDecimal(),
                (int) ($row->legacy ?? 0),
            ];
        }
    }
}
