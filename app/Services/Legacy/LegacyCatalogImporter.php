<?php

namespace App\Services\Legacy;

use App\Actions\Catalog\SaveTopping;
use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\SizePrice;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\Money;
use App\Support\UniqueSlug;
use Database\Seeders\ToppingCategorySeeder;
use Illuminate\Support\Facades\DB;

/**
 * Imports the legacy catalog (tamanos, precios_tam, config extras, toppings)
 * into sizes, base prices, extra prices, toppings and products. Idempotent:
 * everything is matched by normalized name and updated to the legacy values.
 * Toppings duplicated per category ("ambos") become one topping with both
 * categories. Branch overrides are not touched.
 */
class LegacyCatalogImporter
{
    /** Legacy precios_tam / toppings category → new topping mode / category code. */
    private const MODES = ['endulzados' => ToppingMode::Sweet, 'sanisimos' => ToppingMode::Healthy, 'combinados' => ToppingMode::Mixed];

    private const CATEGORIES = ['endulzados' => ToppingCategory::SWEET, 'sanisimos' => ToppingCategory::HEALTHY];

    private const EXTRA_KEYS = ['extra_dul' => ToppingCategory::SWEET, 'extra_san' => ToppingCategory::HEALTHY];

    /** The legacy ice cream types were fixed in the HTML (inventario-legacy §3.1). */
    private const PRODUCTS = ['Natural', 'Sabor', 'Combinado'];

    private const REQUIRED_TABLES = ['tamanos', 'precios_tam', 'toppings', 'config'];

    private LegacyCatalogReport $report;

    public function __construct(private SaveTopping $saveTopping) {}

    public function import(LegacyDatabase $legacy): LegacyCatalogReport
    {
        $missing = array_values(array_filter(self::REQUIRED_TABLES, fn (string $table) => ! $legacy->hasTable($table)));

        if ($missing !== []) {
            throw new \RuntimeException('No es una base del sistema anterior: faltan las tablas '.implode(', ', $missing).'.');
        }

        $this->report = new LegacyCatalogReport;

        DB::transaction(function () use ($legacy) {
            (new ToppingCategorySeeder)->run();

            $this->importExtraPrices($legacy);
            $this->importSizes($legacy);
            $this->importToppings($legacy);
            $this->importProducts($legacy);
        });

        return $this->report;
    }

    private function importExtraPrices(LegacyDatabase $legacy): void
    {
        $config = collect($legacy->rows('SELECT clave, valor FROM config'))->pluck('valor', 'clave');

        foreach (self::EXTRA_KEYS as $key => $code) {
            $category = ToppingCategory::where('code', $code)->sole();
            $price = LegacyDatabase::money($config[$key] ?? null);

            if ($price === null) {
                $this->report->unmapped[] = "Precio de extra {$category->name}: config.{$key} = ".var_export($config[$key] ?? null, true).'; se conserva '.$category->money()->format().'.';

                continue;
            }

            $category->update(['extra_price' => $price->toDecimal()]);
            $this->report->extraPrices[] = "{$category->name} {$price->format()}";
        }
    }

    private function importSizes(LegacyDatabase $legacy): void
    {
        $existing = Size::all()->keyBy(fn (Size $size) => LegacyName::normalize($size->name));
        $legacyPrices = collect($legacy->rows('SELECT tamano_id, categoria, precio, incluidos FROM precios_tam'))->groupBy('tamano_id');
        $legacySizeIds = [];

        foreach ($legacy->rows('SELECT id, nombre, precio_base, orden, activo FROM tamanos ORDER BY orden, id') as $row) {
            $legacySizeIds[] = $row['id'];
            $name = LegacyName::clean((string) $row['nombre']);
            $basePrice = LegacyDatabase::money($row['precio_base']);

            if ($name === '' || $basePrice === null) {
                $this->report->unmapped[] = "Tamaño #{$row['id']} '{$row['nombre']}': nombre o precio base no válido; no se importó.";

                continue;
            }

            $size = $existing[LegacyName::normalize($name)] ?? new Size(['name' => mb_substr($name, 0, 40)]);
            $this->report->count($size->exists ? 'sizes_updated' : 'sizes_created');
            $size->fill(['sort_order' => max(0, (int) $row['orden']), 'is_active' => (bool) $row['activo']])->save();
            $existing[LegacyName::normalize($size->name)] = $size;

            $prices = [ToppingMode::None->value => [$basePrice, 0]];

            foreach ($legacyPrices->get($row['id'], []) as $priceRow) {
                $mode = self::MODES[$priceRow['categoria']] ?? null;
                $price = LegacyDatabase::money($priceRow['precio']);

                if ($mode === null || $price === null) {
                    $this->report->unmapped[] = "Precio de {$size->name} '{$priceRow['categoria']}' = ".var_export($priceRow['precio'], true).': no válido; no se importó.';

                    continue;
                }

                $prices[$mode->value] = [$price, max(0, min(255, (int) $priceRow['incluidos']))];
            }

            $this->saveSizePrices($size, $prices);
        }

        foreach ($legacyPrices->keys()->diff($legacySizeIds) as $orphan) {
            $this->report->unmapped[] = "precios_tam con tamano_id {$orphan} sin tamaño: no se importó.";
        }
    }

    /**
     * @param  array<string, array{0: Money, 1: int}>  $prices  by topping mode value
     */
    private function saveSizePrices(Size $size, array $prices): void
    {
        foreach (ToppingMode::cases() as $mode) {
            $current = SizePrice::where('size_id', $size->id)->where('topping_mode', $mode)->first();

            if (! isset($prices[$mode->value])) {
                if ($current === null) {
                    // The matrix must be complete: the price of "sin toppings", to be reviewed.
                    $prices[$mode->value] = [$prices[ToppingMode::None->value][0], 0];
                    $this->report->unmapped[] = "{$size->name} no tiene precio '{$mode->label()}' en el sistema anterior: se creó con {$prices[$mode->value][0]->format()} y 0 incluidos. Revísalo en Precios.";
                } else {
                    $this->report->unmapped[] = "{$size->name} no tiene precio '{$mode->label()}' en el sistema anterior: se conserva el actual.";

                    continue;
                }
            }

            [$price, $included] = $prices[$mode->value];

            SizePrice::updateOrCreate(
                ['size_id' => $size->id, 'topping_mode' => $mode],
                ['price' => $price->toDecimal(), 'included_toppings' => $mode->allowsToppings() ? $included : 0],
            );
            $this->report->count('prices');
        }
    }

    private function importToppings(LegacyDatabase $legacy): void
    {
        $categoryIds = ToppingCategory::pluck('id', 'code');
        $existing = Topping::all()->keyBy(fn (Topping $topping) => LegacyName::normalize($topping->name));
        $groups = [];

        foreach ($legacy->rows('SELECT id, nombre, categoria, activo FROM toppings ORDER BY id') as $row) {
            $name = LegacyName::clean((string) $row['nombre']);
            $code = self::CATEGORIES[$row['categoria']] ?? null;

            if ($name === '' || $code === null) {
                $this->report->unmapped[] = "Topping #{$row['id']} '{$row['nombre']}' ({$row['categoria']}): sin nombre o categoría desconocida; no se importó.";

                continue;
            }

            $key = LegacyName::normalize($name);
            $groups[$key] ??= ['name' => mb_substr($name, 0, 80), 'codes' => [], 'active' => false, 'rows' => 0];
            $groups[$key]['codes'][$code] = $code;
            $groups[$key]['active'] = $groups[$key]['active'] || (bool) $row['activo'];
            $groups[$key]['rows']++;
        }

        $order = 0;
        foreach ($groups as $key => $group) {
            $order++;
            $topping = $existing[$key] ?? new Topping(['name' => $group['name'], 'sort_order' => $order]);
            $this->report->count($topping->exists ? 'toppings_updated' : 'toppings_created');

            $this->saveTopping->handle(
                $topping,
                ['name' => $topping->name, 'sort_order' => $topping->sort_order, 'is_active' => $group['active']],
                collect(ToppingCategory::ordered()->pluck('code'))
                    ->filter(fn (string $code) => isset($group['codes'][$code]))
                    ->map(fn (string $code) => $categoryIds[$code])
                    ->values()->all(),
            );

            if ($group['rows'] > 1) {
                $this->report->merged[] = "{$topping->name} ({$group['rows']} filas → ".$topping->categories()->ordered()->pluck('name')->join(' y ').')';
            }
        }

        // Names that differ only by a final "s" (Arandano / Arandanos) are reported, not merged.
        foreach (array_keys($groups) as $key) {
            if (str_ends_with($key, 's') && isset($groups[substr($key, 0, -1)])) {
                $this->report->possibleDuplicates[] = $groups[substr($key, 0, -1)]['name'].' / '.$groups[$key]['name'];
            }
        }
    }

    private function importProducts(LegacyDatabase $legacy): void
    {
        $existing = Product::all()->keyBy(fn (Product $product) => LegacyName::normalize($product->name));

        foreach (self::PRODUCTS as $order => $name) {
            if (isset($existing[LegacyName::normalize($name)])) {
                $this->report->count('products_existing');

                continue;
            }

            (new Product(['name' => $name, 'sort_order' => $order + 1, 'is_active' => true, 'show_on_website' => true]))
                ->forceFill(['slug' => UniqueSlug::for(Product::class, $name, 'producto'), 'category_id' => ProductCategory::iceCream()->id])
                ->save();
            $this->report->count('products_created');
        }

        $known = collect(self::PRODUCTS)->map(fn (string $name) => LegacyName::normalize($name));
        $sizes = Size::pluck('name')->map(fn (string $name) => LegacyName::normalize($name));

        if (! $legacy->hasTable('ventas')) {
            return;
        }

        foreach ($legacy->rows('SELECT tipo, count(*) AS total FROM ventas GROUP BY tipo') as $row) {
            if (! $known->contains(LegacyName::normalize((string) $row['tipo']))) {
                $this->report->unmapped[] = "Tipo de helado '{$row['tipo']}' en {$row['total']} líneas de venta: no es Natural, Sabor ni Combinado; no se creó producto.";
            }
        }

        foreach ($legacy->rows('SELECT tam, count(*) AS total FROM ventas GROUP BY tam') as $row) {
            if (! $sizes->contains(LegacyName::normalize((string) $row['tam']))) {
                $this->report->unmapped[] = "Tamaño '{$row['tam']}' en {$row['total']} líneas de venta: no existe en tamaños; quedará solo como texto al migrar ventas.";
            }
        }
    }
}
