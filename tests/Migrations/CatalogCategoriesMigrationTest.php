<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * P-42: the catalog categories migrations on a database with data of the
 * previous shape: existing products and sale lines go to Helados, and the new
 * constraints hold.
 */

afterEach(function () {
    Artisan::call('migrate:fresh');
});

/** Migrations from the first one of P-42 on (later phases add more after it). */
function stepsSinceCatalogCategories(): int
{
    return collect(File::files(database_path('migrations')))
        ->filter(fn (SplFileInfo $file) => $file->getFilename() >= '2026_12_08_000000')
        ->count();
}

it('moves the existing products and sale lines to Helados', function () {
    Artisan::call('migrate:fresh');
    Artisan::call('migrate:rollback', ['--step' => stepsSinceCatalogCategories()]);

    $now = now();
    $branch = DB::table('branches')->insertGetId(['code' => 'PAD', 'name' => 'Pádel', 'slug' => 'padel', 'manual_folio_series' => 'PAD-M', 'ticket_paper_width' => 58, 'created_at' => $now, 'updated_at' => $now]);
    $user = DB::table('users')->insertGetId(['name' => 'Ana', 'username' => 'ana', 'password' => 'x', 'role' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
    $product = DB::table('products')->insertGetId(['name' => 'Natural', 'slug' => 'natural', 'created_at' => $now, 'updated_at' => $now]);
    $size = DB::table('sizes')->insertGetId(['name' => 'Grande', 'created_at' => $now, 'updated_at' => $now]);
    $session = DB::table('cash_sessions')->insertGetId(['branch_id' => $branch, 'scope_key' => 'branch:'.$branch, 'business_date' => $now->toDateString(), 'opened_by' => $user, 'opened_at' => $now, 'opening_float' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    $sale = DB::table('sales')->insertGetId(['branch_id' => $branch, 'cash_session_id' => $session, 'user_id' => $user, 'folio_number' => 1, 'folio' => 'PAD-000001', 'business_date' => $now->toDateString(), 'sold_at' => $now, 'items_count' => 1, 'subtotal' => '115.00', 'total' => '115.00', 'payment_method' => 'cash', 'cash_amount' => '115.00', 'card_amount' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('sale_items')->insert(['sale_id' => $sale, 'branch_id' => $branch, 'line_number' => 1, 'product_id' => $product, 'product_name' => 'Natural', 'size_id' => $size, 'size_name' => 'Grande', 'topping_mode' => 'sweet', 'included_toppings' => 3, 'quantity' => 1, 'unit_price' => '105.00', 'extras_total' => '10.00', 'subtotal' => '115.00', 'discount_amount' => '0.00', 'total' => '115.00', 'created_at' => $now]);

    Artisan::call('migrate');

    $helados = DB::table('product_categories')->where('name', 'Helados')->first();
    expect($helados->kind)->toBe('ice_cream')
        ->and(DB::table('product_categories')->orderBy('sort_order')->pluck('name')->all())->toBe(['Helados', 'Panadería', 'Cafetería'])
        ->and(DB::table('products')->value('category_id'))->toBe($helados->id)
        ->and(DB::table('products')->value('price'))->toBeNull()
        ->and((bool) DB::table('products')->value('all_branches'))->toBeTrue()
        ->and((bool) DB::table('sizes')->value('all_branches'))->toBeTrue();

    $line = DB::table('sale_items')->first();
    expect([$line->kind, $line->category_id, $line->category_name, $line->size_name, $line->topping_mode])
        ->toBe(['ice_cream', $helados->id, 'Helados', 'Grande', 'sweet']);

    // The new constraints are in force.
    $insert = fn (array $overrides) => DB::table('sale_items')->insert([...(array) $line, 'id' => null, 'line_number' => 9, ...$overrides]);
    expect(fn () => $insert(['kind' => 'fixed']))->toThrow(QueryException::class)
        ->and(fn () => $insert(['subtotal' => '120.00', 'total' => '120.00']))->toThrow(QueryException::class)
        ->and(fn () => $insert(['quantity' => 2, 'subtotal' => '220.00', 'total' => '220.00']))->toThrow(QueryException::class);

    $insert([
        'line_number' => 2, 'kind' => 'fixed', 'category_id' => $helados->id + 1, 'category_name' => 'Panadería', 'product_name' => 'Brownie',
        'size_id' => null, 'size_name' => null, 'topping_mode' => null, 'included_toppings' => 0,
        'quantity' => 2, 'unit_price' => '35.00', 'extras_total' => '0.00', 'subtotal' => '70.00', 'total' => '70.00',
    ]);
    expect(DB::table('sale_items')->count())->toBe(2);
});

it('rolls back and migrates again', function () {
    Artisan::call('migrate:fresh');

    expect(Artisan::call('migrate:rollback', ['--step' => stepsSinceCatalogCategories()]))->toBe(0)
        ->and(Artisan::call('migrate'))->toBe(0);
});
