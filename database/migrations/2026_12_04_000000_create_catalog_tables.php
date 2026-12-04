<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog (CAT-01..05, docs/modelo-datos.md §3.2): ice cream types, sizes,
 * fixed topping categories and toppings. Nothing is deleted: is_active.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_website')->default(false);
            $table->timestamps();
        });

        Schema::create('sizes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('topping_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 40);
            $table->decimal('extra_price', 10, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('toppings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('topping_topping_category', function (Blueprint $table) {
            $table->foreignId('topping_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topping_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['topping_id', 'topping_category_id']);
            $table->index('topping_category_id');
        });

        DB::statement("ALTER TABLE topping_categories ADD CONSTRAINT topping_categories_code_check CHECK (code IN ('sweet', 'healthy'))");
        DB::statement('ALTER TABLE topping_categories ADD CONSTRAINT topping_categories_extra_price_check CHECK (extra_price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('topping_topping_category');
        Schema::dropIfExists('toppings');
        Schema::dropIfExists('topping_categories');
        Schema::dropIfExists('sizes');
        Schema::dropIfExists('products');
    }
};
