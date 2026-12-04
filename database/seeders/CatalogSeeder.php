<?php

namespace Database\Seeders;

use App\Actions\Catalog\CreateSize;
use App\Actions\Catalog\SaveTopping;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Support\UniqueSlug;
use Illuminate\Database\Seeder;

/**
 * Initial catalog (docs/modelo-datos.md §7) for local development and tests
 * only: the legacy sizes, prices and toppings. In staging and production the
 * catalog comes from buza:import-legacy-catalog and is captured in the app, so
 * this seeder does nothing there. Idempotent: rows that already exist are
 * never touched (a price edited in the app is kept). No new prices may be
 * added here (P-42): prices are captured in the app.
 */
class CatalogSeeder extends Seeder
{
    private const PRODUCTS = ['Natural', 'Sabor', 'Combinado'];

    /** name => [none, [sweet price, included], [healthy …], [mixed …]] */
    private const SIZES = [
        'Chico' => ['75.00', ['85.00', 2], ['95.00', 2], ['95.00', 2]],
        'Grande' => ['80.00', ['105.00', 3], ['115.00', 2], ['115.00', 2]],
    ];

    private const HEALTHY = [
        'Sal', 'Nuez de castilla', 'Baklava', 'Barrs Keto', 'Cacao organico', 'Coco rayado',
        'Chia Chocolate', 'Pistache triturado', 'Arandano', 'Nuez picada', 'Almendra fileteada',
        'Quinoa Chocolate', 'Avellana tostada', 'Miel', 'Cajeta', 'Pretzel con chocolate',
    ];

    private const BOTH = ['Kiwi', 'Fresa', 'Arandanos', 'Uvas', 'Zarzamora', 'Mango', 'Cerezas'];

    private const SWEET = [
        'Avena', 'Chocolate Turin', 'Cereal taro', 'Cereal de avena', 'Lotus granulado', 'Mazapan',
        'Coco tostado', 'Crema de Lotus', 'Chocolate liquido', 'Katafi', 'Mermelada de fresa',
        'Compota de zarzamora', 'Compota de fresa', 'Chocolate de leche',
        'Cereal de arroz inflado con chocolate', 'Muegano triturado', 'Arandanos macha',
    ];

    public function run(CreateSize $createSize, SaveTopping $saveTopping): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('CatalogSeeder solo corre en local y testing: en este entorno el catálogo se importa (buza:import-legacy-catalog) y se captura en la app.');

            return;
        }

        $this->call(ToppingCategorySeeder::class);

        foreach (self::PRODUCTS as $order => $name) {
            if (! Product::where('name', $name)->exists()) {
                (new Product(['name' => $name, 'sort_order' => $order + 1, 'is_active' => true, 'show_on_website' => true]))
                    ->forceFill(['slug' => UniqueSlug::for(Product::class, $name, 'producto'), 'category_id' => ProductCategory::iceCream()->id])
                    ->save();
            }
        }

        $order = 0;
        foreach (self::SIZES as $name => [$none, $sweet, $healthy, $mixed]) {
            $order++;
            if (! Size::where('name', $name)->exists()) {
                $createSize->handle(['name' => $name, 'sort_order' => $order, 'is_active' => true], [
                    'none' => ['price' => $none, 'included_toppings' => 0],
                    'sweet' => ['price' => $sweet[0], 'included_toppings' => $sweet[1]],
                    'healthy' => ['price' => $healthy[0], 'included_toppings' => $healthy[1]],
                    'mixed' => ['price' => $mixed[0], 'included_toppings' => $mixed[1]],
                ]);
            }
        }

        $categories = ToppingCategory::pluck('id', 'code');
        $toppings = [
            ...array_map(fn ($name) => [$name, [ToppingCategory::HEALTHY]], self::HEALTHY),
            ...array_map(fn ($name) => [$name, [ToppingCategory::SWEET, ToppingCategory::HEALTHY]], self::BOTH),
            ...array_map(fn ($name) => [$name, [ToppingCategory::SWEET]], self::SWEET),
        ];

        foreach ($toppings as $order => [$name, $codes]) {
            if (! Topping::where('name', $name)->exists()) {
                $saveTopping->handle(new Topping, ['name' => $name, 'sort_order' => $order + 1, 'is_active' => true],
                    array_map(fn ($code) => $categories[$code], $codes));
            }
        }
    }
}
