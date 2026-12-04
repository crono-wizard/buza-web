<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS-10, REP-08 (P-42): a sale line is an ice cream (size × mode, quantity 1)
 * or a fixed-price product (no size nor mode, quantity ≥ 1). The category is
 * frozen like the product name. Every existing line is an ice cream of
 * Helados. subtotal = unit_price × quantity + extras_total is enforced: the
 * future import of the legacy history must meet it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('kind', 10)->default('ice_cream')->after('line_number');
            $table->foreignId('category_id')->nullable()->after('kind');
            $table->string('category_name', 60)->nullable()->after('category_id');
        });

        $iceCream = DB::table('product_categories')->where('kind', 'ice_cream')->first(['id', 'name']);
        DB::table('sale_items')->whereNull('category_id')->update([
            'kind' => 'ice_cream',
            'category_id' => $iceCream->id,
            'category_name' => $iceCream->name,
        ]);

        DB::statement('ALTER TABLE sale_items DROP CONSTRAINT sale_items_topping_mode_check');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('kind', 10)->default(null)->change();
            $table->foreignId('category_id')->nullable(false)->change();
            $table->string('category_name', 60)->nullable(false)->change();
            $table->foreignId('size_id')->nullable()->change();
            $table->string('size_name', 40)->nullable()->change();
            $table->string('topping_mode', 10)->nullable()->change();
            $table->unsignedTinyInteger('included_toppings')->default(0)->change();
            $table->foreign('category_id')->references('id')->on('product_categories');
            $table->index('category_id');
        });

        foreach ([
            'sale_items_kind_check' => "kind IN ('ice_cream', 'fixed')",
            'sale_items_topping_mode_check' => "topping_mode IS NULL OR topping_mode IN ('none', 'sweet', 'healthy', 'mixed')",
            'sale_items_ice_cream_check' => "kind <> 'ice_cream' OR (size_id IS NOT NULL AND size_name IS NOT NULL AND topping_mode IS NOT NULL AND quantity = 1)",
            'sale_items_fixed_check' => "kind <> 'fixed' OR (size_id IS NULL AND size_name IS NULL AND topping_mode IS NULL AND included_toppings = 0 AND extras_total = 0)",
            'sale_items_subtotal_check' => 'subtotal = unit_price * quantity + extras_total',
        ] as $name => $check) {
            DB::statement("ALTER TABLE sale_items ADD CONSTRAINT {$name} CHECK ({$check})");
        }
    }

    public function down(): void
    {
        foreach (['sale_items_kind_check', 'sale_items_topping_mode_check', 'sale_items_ice_cream_check', 'sale_items_fixed_check', 'sale_items_subtotal_check'] as $name) {
            DB::statement("ALTER TABLE sale_items DROP CONSTRAINT {$name}");
        }

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropIndex(['category_id']);
            $table->dropColumn(['kind', 'category_id', 'category_name']);
        });

        DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_topping_mode_check CHECK (topping_mode IN ('none', 'sweet', 'healthy', 'mixed'))");
    }
};
