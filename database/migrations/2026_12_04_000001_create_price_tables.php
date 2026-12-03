<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prices (PRE-01..03, docs/modelo-datos.md §3.2): base matrix size × topping
 * mode with global included toppings, and per-branch overrides of the price of
 * a combination and of the extra price of a category. No override row = base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('size_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('size_id')->constrained()->cascadeOnDelete();
            $table->string('topping_mode', 10);
            $table->decimal('price', 10, 2);
            $table->unsignedTinyInteger('included_toppings')->default(0);
            $table->timestamps();
            $table->unique(['size_id', 'topping_mode']);
        });

        Schema::create('branch_size_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('size_price_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 10, 2);
            $table->timestamps();
            $table->unique(['branch_id', 'size_price_id']);
        });

        Schema::create('branch_topping_category_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topping_category_id')->constrained()->cascadeOnDelete();
            $table->decimal('extra_price', 10, 2);
            $table->timestamps();
            $table->unique(['branch_id', 'topping_category_id'], 'branch_topping_category_unique');
        });

        DB::statement("ALTER TABLE size_prices ADD CONSTRAINT size_prices_topping_mode_check CHECK (topping_mode IN ('none', 'sweet', 'healthy', 'mixed'))");
        DB::statement('ALTER TABLE size_prices ADD CONSTRAINT size_prices_price_check CHECK (price >= 0)');
        DB::statement("ALTER TABLE size_prices ADD CONSTRAINT size_prices_included_check CHECK (topping_mode <> 'none' OR included_toppings = 0)");
        DB::statement('ALTER TABLE branch_size_prices ADD CONSTRAINT branch_size_prices_price_check CHECK (price >= 0)');
        DB::statement('ALTER TABLE branch_topping_category_prices ADD CONSTRAINT branch_topping_category_prices_price_check CHECK (extra_price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_topping_category_prices');
        Schema::dropIfExists('branch_size_prices');
        Schema::dropIfExists('size_prices');
    }
};
