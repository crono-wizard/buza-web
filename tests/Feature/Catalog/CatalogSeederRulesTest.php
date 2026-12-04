<?php

use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\ToppingCategory;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\ToppingCategorySeeder;

/*
 * P-42: no seeder overwrites data captured in the app; CatalogSeeder only
 * runs in local and testing.
 */

it('keeps a price edited in the app when the seeders run again', function () {
    $this->seed(CatalogSeeder::class);

    $grande = Size::where('name', 'Grande')->sole();
    $grande->prices()->where('topping_mode', ToppingMode::Sweet)->update(['price' => '109.00', 'included_toppings' => 4]);
    ToppingCategory::where('code', 'sweet')->update(['extra_price' => '12.00', 'name' => 'Dulces']);
    Product::where('name', 'Natural')->update(['description' => 'Editado']);

    $this->seed(CatalogSeeder::class);
    $this->seed(ToppingCategorySeeder::class);

    $sweet = $grande->prices()->where('topping_mode', ToppingMode::Sweet)->sole();
    expect($sweet->price)->toBe('109.00')->and($sweet->included_toppings)->toBe(4)
        ->and(ToppingCategory::where('code', 'sweet')->sole())->extra_price->toBe('12.00')->name->toBe('Dulces')
        ->and(Product::where('name', 'Natural')->sole()->description)->toBe('Editado');
});

it('puts the seeded ice cream types in Helados, without price', function () {
    $this->seed(CatalogSeeder::class);

    expect(Product::pluck('category_id')->unique()->all())->toBe([ProductCategory::iceCream()->id])
        ->and(Product::whereNotNull('price')->count())->toBe(0);
});

it('does nothing outside local and testing', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    // Directly: db:seed would ask for confirmation in production.
    (new CatalogSeeder)->setContainer(app())->__invoke();

    expect(Size::count())->toBe(0)->and(Product::count())->toBe(0);
})->with(['production', 'staging']);

it('never adds prices of fixed-price products', function () {
    $this->seed(CatalogSeeder::class);

    expect(Product::fixedPrice()->count())->toBe(0)
        ->and(DB::table('branch_product_prices')->count())->toBe(0);
});
