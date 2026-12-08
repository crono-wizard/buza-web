<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * P-47: the standalone topping lines migration changes only the structure
 * (existing rows stay as they were), its CHECKs hold, and rolling back fails
 * while topping lines exist.
 */

afterEach(function () {
    Artisan::call('migrate:fresh');
});

/** Migrations from the one of P-47 on (later phases add more after it). */
function stepsSinceStandaloneToppings(): int
{
    return collect(File::files(database_path('migrations')))
        ->filter(fn (SplFileInfo $file) => $file->getFilename() >= '2026_12_10_000000')
        ->count();
}

/** A sale of PAD with one ice cream line (+ an included topping), in the previous shape. Returns [sale, item, category]. */
function previousShapeSale(): array
{
    $now = now()->startOfSecond();
    $branch = DB::table('branches')->insertGetId(['code' => 'PAD', 'name' => 'Pádel', 'slug' => 'padel', 'manual_folio_series' => 'PAD-M', 'ticket_paper_width' => 58, 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['name' => 'Ana', 'username' => 'ana', 'password' => 'x', 'role' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
    $helados = DB::table('product_categories')->where('kind', 'ice_cream')->value('id');
    $product = DB::table('products')->insertGetId(['name' => 'Natural', 'slug' => 'natural', 'category_id' => $helados, 'created_at' => $now, 'updated_at' => $now]);
    $size = DB::table('sizes')->insertGetId(['name' => 'Grande', 'created_at' => $now, 'updated_at' => $now]);
    $category = DB::table('topping_categories')->insertGetId(['code' => 'sweet', 'name' => 'Endulzados', 'extra_price' => '10.00', 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $topping = DB::table('toppings')->insertGetId(['name' => 'Nuez', 'created_at' => $now, 'updated_at' => $now]);
    $session = DB::table('cash_sessions')->insertGetId(['branch_id' => $branch, 'scope_key' => 'branch:'.$branch, 'business_date' => $now->toDateString(), 'opened_by' => $user, 'opened_at' => $now, 'opening_float' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    $sale = DB::table('sales')->insertGetId(['branch_id' => $branch, 'cash_session_id' => $session, 'user_id' => $user, 'folio_number' => 1, 'folio' => 'PAD-000001', 'business_date' => $now->toDateString(), 'sold_at' => $now, 'items_count' => 1, 'subtotal' => '105.00', 'total' => '105.00', 'payment_method' => 'cash', 'cash_amount' => '105.00', 'card_amount' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    $item = DB::table('sale_items')->insertGetId(['sale_id' => $sale, 'branch_id' => $branch, 'line_number' => 1, 'kind' => 'ice_cream', 'category_id' => $helados, 'category_name' => 'Helados', 'product_id' => $product, 'product_name' => 'Natural', 'size_id' => $size, 'size_name' => 'Grande', 'topping_mode' => 'sweet', 'included_toppings' => 3, 'quantity' => 1, 'unit_price' => '105.00', 'extras_total' => '0.00', 'subtotal' => '105.00', 'discount_amount' => '0.00', 'total' => '105.00', 'created_at' => $now]);
    DB::table('sale_item_toppings')->insert(['sale_item_id' => $item, 'topping_id' => $topping, 'topping_name' => 'Nuez', 'topping_category_id' => $category, 'kind' => 'included', 'unit_price' => '0.00', 'created_at' => $now]);

    return [$sale, $item, $category];
}

/** A standalone topping line ("2 x Nuez") of the sale. */
function standaloneRow(int $sale, int $line, array $overrides = []): array
{
    return ['sale_id' => $sale, 'branch_id' => DB::table('sales')->where('id', $sale)->value('branch_id'),
        'line_number' => $line, 'kind' => 'topping', 'category_id' => null, 'category_name' => 'Toppings sueltos', 'product_id' => null, 'product_name' => 'Nuez',
        'size_id' => null, 'size_name' => null, 'topping_mode' => null, 'included_toppings' => 0, 'quantity' => 2, 'unit_price' => '10.00',
        'extras_total' => '0.00', 'subtotal' => '20.00', 'discount_amount' => '0.00', 'total' => '20.00', 'created_at' => now(), ...$overrides];
}

it('keeps every existing row as it was', function () {
    Artisan::call('migrate:fresh');
    Artisan::call('migrate:rollback', ['--step' => stepsSinceStandaloneToppings()]);
    [$sale] = previousShapeSale();
    $before = [DB::table('sales')->get()->toArray(), DB::table('sale_items')->get()->toArray(), DB::table('sale_item_toppings')->get()->toArray()];

    Artisan::call('migrate');

    expect([DB::table('sales')->get()->toArray(), DB::table('sale_items')->get()->toArray(), DB::table('sale_item_toppings')->get()->toArray()])->toEqual($before);
});

it('enforces the CHECKs of each line kind and of the standalone topping', function () {
    [$sale, $item, $category] = previousShapeSale();
    $line = DB::table('sale_items')->insertGetId(standaloneRow($sale, 2));
    $topping = DB::table('toppings')->value('id');
    DB::table('sale_item_toppings')->insert(['sale_item_id' => $line, 'topping_id' => $topping, 'topping_name' => 'Nuez', 'topping_category_id' => $category, 'kind' => 'standalone', 'unit_price' => '10.00', 'created_at' => now()]);

    $fails = fn (string $table, array $row) => expect(fn () => DB::table($table)->insert($row))->toThrow(QueryException::class);
    $helados = DB::table('product_categories')->where('kind', 'ice_cream')->value('id');
    $product = DB::table('products')->value('id');

    // A topping line has no product, product category, size, mode, included toppings nor extras.
    $fails('sale_items', standaloneRow($sale, 3, ['product_id' => $product]));
    $fails('sale_items', standaloneRow($sale, 3, ['category_id' => $helados]));
    $fails('sale_items', standaloneRow($sale, 3, ['topping_mode' => 'sweet']));
    $fails('sale_items', standaloneRow($sale, 3, ['extras_total' => '5.00', 'subtotal' => '25.00', 'total' => '25.00']));
    // Ice cream and fixed lines still need a product and a product category; unknown kinds are refused.
    $fails('sale_items', standaloneRow($sale, 3, ['kind' => 'fixed']));
    $fails('sale_items', standaloneRow($sale, 3, ['kind' => 'combo']));
    // A standalone topping has its topping; included toppings stay at $0.
    $fails('sale_item_toppings', ['sale_item_id' => $line, 'topping_id' => null, 'topping_name' => 'Nuez', 'topping_category_id' => $category, 'kind' => 'standalone', 'unit_price' => '10.00', 'created_at' => now()]);
    $fails('sale_item_toppings', ['sale_item_id' => $item, 'topping_id' => $topping, 'topping_name' => 'Nuez', 'topping_category_id' => $category, 'kind' => 'included', 'unit_price' => '1.00', 'created_at' => now()]);
    $fails('sale_item_toppings', ['sale_item_id' => $item, 'topping_id' => $topping, 'topping_name' => 'Nuez', 'topping_category_id' => $category, 'kind' => 'gift', 'unit_price' => '0.00', 'created_at' => now()]);

    expect(DB::table('sale_items')->where('kind', 'topping')->count())->toBe(1);
});

it('rolls back and migrates again, and refuses to roll back while topping lines exist', function () {
    Artisan::call('migrate:fresh');
    expect(Artisan::call('migrate:rollback', ['--step' => stepsSinceStandaloneToppings()]))->toBe(0)
        ->and(collect(DB::select("SHOW COLUMNS FROM sale_items WHERE Field = 'product_id'"))->first()->Null)->toBe('NO')
        ->and(Artisan::call('migrate'))->toBe(0)
        ->and(collect(DB::select("SHOW COLUMNS FROM sale_items WHERE Field = 'product_id'"))->first()->Null)->toBe('YES');

    [$sale] = previousShapeSale();
    DB::table('sale_items')->insert(standaloneRow($sale, 2));

    expect(fn () => Artisan::call('migrate:rollback', ['--step' => stepsSinceStandaloneToppings()]))->toThrow(RuntimeException::class, 'hay ventas con toppings sueltos');
    expect(DB::table('sale_items')->where('kind', 'topping')->count())->toBe(1);
});
