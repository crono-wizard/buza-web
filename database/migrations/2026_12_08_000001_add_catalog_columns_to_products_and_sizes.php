<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CAT-07..09, PRE-07..08 (P-42):
 * - products.category_id: existing products (ice cream types) go to Helados.
 * - products.price: base price of a fixed-price product, null = "Sin precio".
 *   Same type as branch_size_prices.price, read as Money.
 * - all_branches on products and sizes; when false, branch_product /
 *   branch_size list the branches where it is sold.
 * - branch_product_prices: per-branch override, as branch_size_prices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('id');
            $table->decimal('price', 10, 2)->nullable()->after('description');
            $table->boolean('all_branches')->default(true)->after('is_active');
        });

        $iceCream = DB::table('product_categories')->where('kind', 'ice_cream')->value('id');
        DB::table('products')->whereNull('category_id')->update(['category_id' => $iceCream]);

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable(false)->change();
            $table->foreign('category_id')->references('id')->on('product_categories');
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_check CHECK (price IS NULL OR price >= 0)');

        Schema::table('sizes', function (Blueprint $table) {
            $table->boolean('all_branches')->default(true)->after('is_active');
        });

        Schema::create('branch_product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        DB::statement('ALTER TABLE branch_product_prices ADD CONSTRAINT branch_product_prices_price_check CHECK (price >= 0)');

        Schema::create('branch_product', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'product_id']);
            $table->index('product_id');
        });

        Schema::create('branch_size', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('size_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'size_id']);
            $table->index('size_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_size');
        Schema::dropIfExists('branch_product');
        Schema::dropIfExists('branch_product_prices');

        Schema::table('sizes', fn (Blueprint $table) => $table->dropColumn('all_branches'));

        DB::statement('ALTER TABLE products DROP CONSTRAINT products_price_check');

        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropColumn(['category_id', 'price', 'all_branches']);
        });
    }
};
