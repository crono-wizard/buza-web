<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CAT-07 (P-42): product categories. Helados (kind ice_cream) is priced by the
 * size × mode matrix with toppings; every other category is "fixed": each
 * product has its own price. The three initial categories are inserted here
 * (not by a seeder) because Helados must exist to assign the existing
 * products and sale lines. No prices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('kind', 10);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE product_categories ADD CONSTRAINT product_categories_kind_check CHECK (kind IN ('ice_cream', 'fixed'))");

        $now = now();
        DB::table('product_categories')->insertOrIgnore([
            ['name' => 'Helados', 'kind' => 'ice_cream', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Panadería', 'kind' => 'fixed', 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cafetería', 'kind' => 'fixed', 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('product_categories');
    }
};
