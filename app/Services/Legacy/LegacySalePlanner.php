<?php

namespace App\Services\Legacy;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\ToppingKind;
use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\Money;
use Illuminate\Support\Collection;

/**
 * Turns the legacy rows into the sales to insert, without writing anything
 * (the whole --dry-run). P-02/P-45: one sale per (fecha, hora, vendor, folio);
 * amounts as recorded, never recalculated; names mapped to the catalog by
 * normalized name, active or not, sold in PAD or not.
 */
class LegacySalePlanner
{
    public const DISCOUNT_REASON = 'Importado del sistema anterior';

    private const MODES = ['sin' => ToppingMode::None, 'endulzados' => ToppingMode::Sweet, 'sanisimos' => ToppingMode::Healthy, 'combinados' => ToppingMode::Mixed];

    private const DISCOUNTS = ['' => DiscountType::None, 'porcentaje' => DiscountType::Percent, 'monto' => DiscountType::Amount];

    private const LEGACY_CATEGORIES = ['endulzados' => ToppingCategory::SWEET, 'sanisimos' => ToppingCategory::HEALTHY];

    /** @var array<string, Product> */
    private array $products;

    /** @var array<string, Size> */
    private array $sizes;

    /** @var array<string, Topping> */
    private array $toppings;

    /** @var array<string, list<string>> legacy topping name → category codes (legacy `toppings` table) */
    private array $legacyToppings;

    /** @var array<string, ToppingCategory> by code */
    private array $categories;

    /** @var array<string, ?Money> extra price by category code (legacy config) */
    private array $extraPrices;

    private ProductCategory $iceCream;

    private LegacySalesReport $report;

    /**
     * @param  list<array<string, mixed>>  $rows  from LegacySalesReader
     * @return list<array<string, mixed>> sales to insert, oldest first
     */
    public function plan(LegacyDatabase $legacy, array $rows, int $branchId, LegacySalesReport $report): array
    {
        $this->report = $report;
        $this->loadCatalog($legacy);

        $imported = SaleItem::whereNotNull('legacy_id_ext')->pluck('legacy_checksum', 'legacy_id_ext')->all();
        $report->initial = ! Sale::acrossBranches()->where('is_legacy', true)->exists();

        $groups = collect($rows)
            ->groupBy(fn (array $row) => implode("\x1F", [$row['fecha'], $row['hora'], $row['vendor'], $row['folio']]))
            ->sortBy(fn (Collection $lines) => [$lines->min('sold_at')->getTimestamp(), $lines->min('id')])
            ->values();

        $report->sourceSales = $groups->count();
        $new = [];

        foreach ($groups as $lines) {
            $lines = $lines->sortBy([['linea', 'asc'], ['id', 'asc']])->values();
            $known = $lines->filter(fn (array $row) => array_key_exists($row['id_ext'], $imported));

            foreach ($known as $row) {
                if ($imported[$row['id_ext']] !== $row['checksum']) {
                    $report->changes[] = "{$row['id_ext']}: cambió en el origen después de importarse; no se tocó.";
                }
            }

            if ($known->isEmpty()) {
                $new[] = $lines;

                continue;
            }

            $report->alreadyImportedSales++;

            if ($known->count() < $lines->count()) {
                $ids = $lines->reject(fn (array $row) => array_key_exists($row['id_ext'], $imported))->pluck('id_ext')->implode(', ');
                $report->changes[] = 'Venta ya importada ('.LegacySalesReader::describe($lines->first())."): líneas nuevas en el origen ({$ids}); no se tocaron.";
            }
        }

        $folios = new LegacyFolioAssigner($branchId);
        $sales = [];

        foreach ($new as $lines) {
            $sale = $this->sale($lines, $folios);

            if ($sale !== null) {
                $sales[] = $sale;
            }
        }

        $report->legFolios = $folios->legFolios;
        $report->keptFolios = $folios->kept;
        $report->maxKeptFolio = $folios->maxKept;

        return $sales;
    }

    private function loadCatalog(LegacyDatabase $legacy): void
    {
        $this->iceCream = ProductCategory::iceCream();
        $byName = fn ($models) => $models->keyBy(fn ($model) => LegacyName::normalize($model->name))->all();

        $this->products = $byName(Product::where('category_id', $this->iceCream->id)->get());
        $this->sizes = $byName(Size::all());
        $this->toppings = $byName(Topping::with('categories')->get());
        $this->categories = ToppingCategory::all()->keyBy('code')->all();

        $this->legacyToppings = [];

        if ($legacy->hasTable('toppings')) {
            foreach ($legacy->rows('SELECT nombre, categoria FROM toppings') as $row) {
                $code = self::LEGACY_CATEGORIES[LegacyName::normalize((string) $row['categoria'])] ?? null;

                if ($code !== null) {
                    $this->legacyToppings[LegacyName::normalize((string) $row['nombre'])][] = $code;
                }
            }
        }

        $config = $legacy->hasTable('config') ? collect($legacy->rows('SELECT clave, valor FROM config'))->pluck('valor', 'clave') : collect();
        $this->extraPrices = [
            ToppingCategory::SWEET => LegacyDatabase::money($config['extra_dul'] ?? null),
            ToppingCategory::HEALTHY => LegacyDatabase::money($config['extra_san'] ?? null),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return ?array<string, mixed> null when it cannot be imported (reported as error)
     */
    private function sale(Collection $lines, LegacyFolioAssigner $folios): ?array
    {
        $first = $lines->first();
        $where = LegacySalesReader::describe($first);
        $discount = self::DISCOUNTS[$first['descuento_tipo']] ?? null;

        if ($lines->unique(fn (array $row) => $row['descuento_tipo'].'|'.$row['descuento_valor']->toDecimal())->count() > 1) {
            $this->report->errors[] = "{$where}: el tipo o valor del descuento cambia entre líneas.";

            return null;
        }

        if ($discount === null) {
            $this->report->errors[] = "{$where}: tipo de descuento desconocido ({$first['descuento_tipo']}).";

            return null;
        }

        $planned = [];

        foreach ($lines as $index => $row) {
            $line = $this->line($row, $index + 1);

            if ($line === null) {
                return null;
            }

            $planned[] = $line;
        }

        $sum = fn (string $key) => $lines->reduce(fn (Money $carry, array $row) => $carry->plus($row[$key]), Money::zero());
        $total = $sum('total');
        $cash = $sum('pago_efectivo');
        $card = $sum('pago_tarjeta');
        $discountTotal = $sum('descuento_monto');

        if ($discount === DiscountType::None && ! $discountTotal->isZero()) {
            $this->report->errors[] = "{$where}: tiene importe de descuento sin tipo.";

            return null;
        }

        [$folio, $number] = $folios->assign($first['folio'], $where);
        $this->countMonth($first['fecha'], $total, $cash, $card);
        $this->report->salesToImport++;
        $this->report->linesToImport += count($planned);

        return [
            'vendor' => $first['vendor'],
            'folio' => $folio,
            'folio_number' => $number,
            'legacy_folio' => mb_substr($first['folio'], 0, 20),
            'business_date' => $first['fecha'],
            'sold_at' => $lines->min('sold_at'),
            'items_count' => count($planned),
            'subtotal' => $total->plus($discountTotal)->toDecimal(),
            'discount_type' => $discount,
            'discount_value' => $first['descuento_valor']->toDecimal(),
            'discount_total' => $discountTotal->toDecimal(),
            'discount_reason' => $discount === DiscountType::None ? null : self::DISCOUNT_REASON,
            'total' => $total->toDecimal(),
            'payment_method' => match (true) {
                $card->isZero() => PaymentMethod::Cash,
                $cash->isZero() => PaymentMethod::Card,
                default => PaymentMethod::Mixed,
            },
            'cash_amount' => $cash->toDecimal(),
            'card_amount' => $card->toDecimal(),
            'lines' => $planned,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return ?array<string, mixed>
     */
    private function line(array $row, int $number): ?array
    {
        $product = $this->products[LegacyName::normalize($row['tipo'])] ?? null;
        $size = $this->sizes[LegacyName::normalize($row['tam'])] ?? null;
        $mode = self::MODES[$row['tipo_top']] ?? null;

        foreach (['producto' => [$product, $row['tipo']], 'tamaño' => [$size, $row['tam']], 'modalidad' => [$mode, $row['tipo_top']]] as $what => [$found, $name]) {
            if ($found === null) {
                $this->report->unmapped[] = "{$row['id_ext']}: {$what} \"{$name}\" no existe en el catálogo (bloquea la importación).";
                $this->report->blockingUnmapped++;

                return null;
            }
        }

        $subtotal = $row['total']->plus($row['descuento_monto']);

        return [
            'legacy_id_ext' => $row['id_ext'],
            'legacy_checksum' => $row['checksum'],
            'line_number' => $number,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'category_id' => $this->iceCream->id,
            'category_name' => $this->iceCream->name,
            'size_id' => $size->id,
            'size_name' => $size->name,
            'topping_mode' => $mode,
            'included_toppings' => $mode === ToppingMode::None ? 0 : min(255, $row['qty_top']),
            'unit_price' => $subtotal->minus($row['extra_monto'])->toDecimal(),
            'extras_total' => $row['extra_monto']->toDecimal(),
            'subtotal' => $subtotal->toDecimal(),
            'discount_amount' => $row['descuento_monto']->toDecimal(),
            'total' => $row['total']->toDecimal(),
            'note' => $row['nota'] === null ? null : mb_substr($row['nota'], 0, 255),
            'created_at' => $row['sold_at'],
            'toppings' => $this->toppingRows($row, $mode),
        ];
    }

    /**
     * Legacy `toppings` mixes included and extras: the last qty_extra_dul names
     * before the last qty_extra_san are the extras, when the counts and the
     * legacy extra prices add up to extra_monto. Otherwise every name is an
     * included topping and the extras stay only in extras_total.
     *
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private function toppingRows(array $row, ToppingMode $mode): array
    {
        $names = $row['toppings'];
        $sweet = $row['qty_extra_dul'];
        $healthy = $row['qty_extra_san'];
        $extras = $sweet + $healthy;
        $kinds = array_fill(0, count($names), [ToppingKind::Included, null]);

        if ($extras > 0) {
            $sweetPrice = $this->extraPrices[ToppingCategory::SWEET];
            $healthyPrice = $this->extraPrices[ToppingCategory::HEALTHY];
            $fits = count($names) >= $extras && count($names) - $extras <= $row['qty_top']
                && $sweetPrice !== null && $healthyPrice !== null
                && $sweetPrice->times($sweet)->plus($healthyPrice->times($healthy))->equals($row['extra_monto']);

            if ($fits) {
                $this->report->positionalExtrasLines++;
                $start = count($names) - $extras;

                foreach (range(0, $extras - 1) as $offset) {
                    $kinds[$start + $offset] = [ToppingKind::Extra, $offset < $sweet ? ToppingCategory::SWEET : ToppingCategory::HEALTHY];
                }
            } else {
                $this->report->extrasFallback[] = "{$row['id_ext']}: ".count($names)." toppings para {$extras} extras de {$row['extra_monto']->format()}; todos como incluidos, los extras solo en el importe.";
            }
        }

        $rows = [];

        foreach ($names as $index => $name) {
            [$kind, $code] = $kinds[$index];
            $topping = $this->toppings[LegacyName::normalize($name)] ?? null;

            if ($topping === null) {
                $this->report->unmapped[] = "{$row['id_ext']}: topping \"{$name}\" no existe en el catálogo; se importa solo con el nombre.";
            }

            $code ??= $this->includedCategory($topping, $name, $mode);

            $rows[] = [
                'topping_id' => $topping?->id,
                'topping_name' => mb_substr($topping?->name ?? $name, 0, 80),
                'topping_category_id' => $this->categories[$code]->id,
                'kind' => $kind->value,
                'unit_price' => $kind === ToppingKind::Extra ? $this->extraPrices[$code]->toDecimal() : '0.00',
                'created_at' => $row['sold_at'],
            ];
        }

        return $rows;
    }

    /** Its only category; in both, the one of the line's mode (Endulzados for Mixto). */
    private function includedCategory(?Topping $topping, string $name, ToppingMode $mode): string
    {
        $codes = $topping?->categories->pluck('code')->all() ?: ($this->legacyToppings[LegacyName::normalize($name)] ?? []);
        $codes = array_values(array_unique($codes));

        if (count($codes) === 1) {
            return $codes[0];
        }

        return $mode === ToppingMode::Healthy ? ToppingCategory::HEALTHY : ToppingCategory::SWEET;
    }

    private function countMonth(string $date, Money $net, Money $cash, Money $card): void
    {
        $month = substr($date, 0, 7);
        $this->report->byMonth[$month] ??= ['sales' => 0, 'net' => Money::zero(), 'cash' => Money::zero(), 'card' => Money::zero()];
        $this->report->byMonth[$month]['sales']++;

        foreach (['net' => $net, 'cash' => $cash, 'card' => $card] as $key => $amount) {
            $this->report->byMonth[$month][$key] = $this->report->byMonth[$month][$key]->plus($amount);
        }

        ksort($this->report->byMonth);
    }
}
