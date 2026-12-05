<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P-47: a sale line can be a standalone topping ("2 x Kiwi (extra endulzado)"):
 * kind "topping", no product nor product category, priced at the extra price
 * of its topping category, with exactly one sale_item_toppings child of kind
 * "standalone" (that rule spans two tables: CompleteSale enforces it).
 *
 * Only the structure changes: no existing row is updated. Rolling back fails
 * while topping lines exist.
 */
return new class extends Migration
{
    private const ITEM_CHECKS = [
        'sale_items_kind_check' => "kind IN ('ice_cream', 'fixed', 'topping')",
        'sale_items_product_check' => "kind = 'topping' OR (product_id IS NOT NULL AND category_id IS NOT NULL)",
        'sale_items_topping_check' => "kind <> 'topping' OR (product_id IS NULL AND category_id IS NULL AND size_id IS NULL AND size_name IS NULL AND topping_mode IS NULL AND included_toppings = 0 AND extras_total = 0)",
    ];

    private const TOPPING_CHECKS = [
        'sale_item_toppings_kind_check' => "kind IN ('included', 'extra', 'standalone')",
        'sale_item_toppings_price_check' => "kind IN ('extra', 'standalone') OR unit_price = 0",
        'sale_item_toppings_standalone_check' => "kind <> 'standalone' OR topping_id IS NOT NULL",
    ];

    public function up(): void
    {
        DB::statement('ALTER TABLE sale_items DROP CONSTRAINT sale_items_kind_check');
        DB::statement('ALTER TABLE sale_item_toppings DROP CONSTRAINT sale_item_toppings_kind_check');
        DB::statement('ALTER TABLE sale_item_toppings DROP CONSTRAINT sale_item_toppings_price_check');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->change();
            $table->foreignId('category_id')->nullable()->change();
        });

        $this->addChecks('sale_items', self::ITEM_CHECKS);
        $this->addChecks('sale_item_toppings', self::TOPPING_CHECKS);
    }

    public function down(): void
    {
        if (DB::table('sale_items')->where('kind', 'topping')->exists()) {
            throw new RuntimeException('No se puede revertir: hay ventas con toppings sueltos (P-47).');
        }

        foreach (array_keys(self::ITEM_CHECKS) as $name) {
            DB::statement("ALTER TABLE sale_items DROP CONSTRAINT {$name}");
        }

        foreach (array_keys(self::TOPPING_CHECKS) as $name) {
            DB::statement("ALTER TABLE sale_item_toppings DROP CONSTRAINT {$name}");
        }

        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable(false)->change();
            $table->foreignId('category_id')->nullable(false)->change();
        });

        $this->addChecks('sale_items', ['sale_items_kind_check' => "kind IN ('ice_cream', 'fixed')"]);
        $this->addChecks('sale_item_toppings', [
            'sale_item_toppings_kind_check' => "kind IN ('included', 'extra')",
            'sale_item_toppings_price_check' => "kind = 'extra' OR unit_price = 0",
        ]);
    }

    /**
     * @param  array<string, string>  $checks
     */
    private function addChecks(string $table, array $checks): void
    {
        foreach ($checks as $name => $check) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$check})");
        }
    }
};
