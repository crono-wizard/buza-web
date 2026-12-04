<?php

use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\Size;
use App\Models\SizePrice;
use App\Models\Topping;
use App\Models\ToppingCategory;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ToppingCategorySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Catalog seeders (docs/modelo-datos.md §7) and database constraints (§3.2).
 */

describe('seeders', function () {
    it('creates the two fixed topping categories once', function () {
        $this->seed(ToppingCategorySeeder::class);
        ToppingCategory::where('code', 'sweet')->update(['extra_price' => '11.00']);
        $this->seed(ToppingCategorySeeder::class);

        expect(ToppingCategory::ordered()->get()->map->only(['code', 'name', 'extra_price'])->all())->toBe([
            ['code' => 'sweet', 'name' => 'Endulzados', 'extra_price' => '11.00'],
            ['code' => 'healthy', 'name' => 'Sanísimos', 'extra_price' => '15.00'],
        ]);
    });

    it('seeds the legacy catalog idempotently', function () {
        $this->seed(CatalogSeeder::class);
        $this->seed(CatalogSeeder::class);

        $chico = Size::where('name', 'Chico')->sole()->load('prices');
        $grande = Size::where('name', 'Grande')->sole()->load('prices');

        expect(Product::ordered()->pluck('name')->all())->toBe(['Natural', 'Sabor', 'Combinado'])
            ->and(Size::count())->toBe(2)
            ->and($chico->priceFor(ToppingMode::None)->price)->toBe('75.00')
            ->and($chico->priceFor(ToppingMode::Mixed))->price->toBe('95.00')->included_toppings->toBe(2)
            ->and($grande->priceFor(ToppingMode::Sweet))->price->toBe('105.00')->included_toppings->toBe(3)
            ->and(Topping::count())->toBe(40)
            ->and(Topping::where('name', 'Kiwi')->sole()->categories()->count())->toBe(2)
            ->and(Topping::where('name', 'Sal')->sole()->categories()->pluck('code')->all())->toBe(['healthy'])
            ->and(DB::table('topping_topping_category')->count())->toBe(47);
    });
});

describe('constraints', function () {
    beforeEach(function () {
        toppingCategories();
        $this->size = Size::factory()->create();
    });

    it('rejects invalid price rows', function (array $row) {
        expect(fn () => DB::table('size_prices')->insert($row + ['size_id' => $this->size->id]))->toThrow(QueryException::class);
    })->with([
        'unknown mode' => [['topping_mode' => 'salty', 'price' => 10, 'included_toppings' => 0]],
        'negative price' => [['topping_mode' => 'sweet', 'price' => -1, 'included_toppings' => 0]],
        'included without toppings' => [['topping_mode' => 'none', 'price' => 10, 'included_toppings' => 1]],
    ]);

    it('has one price per size and mode', function () {
        SizePrice::create(['size_id' => $this->size->id, 'topping_mode' => ToppingMode::Sweet, 'price' => '10', 'included_toppings' => 1]);

        expect(fn () => SizePrice::create(['size_id' => $this->size->id, 'topping_mode' => ToppingMode::Sweet, 'price' => '11', 'included_toppings' => 1]))
            ->toThrow(QueryException::class);
    });

    it('rejects negative extras, unknown categories and duplicated names', function () {
        expect(fn () => DB::table('topping_categories')->insert(['code' => 'salty', 'name' => 'x', 'extra_price' => 1]))->toThrow(QueryException::class)
            ->and(fn () => ToppingCategory::where('code', 'sweet')->update(['extra_price' => -1]))->toThrow(QueryException::class);

        Topping::factory()->create(['name' => 'Cajeta']);
        expect(fn () => Topping::factory()->create(['name' => 'CAJETA']))->toThrow(QueryException::class);
    });
});
