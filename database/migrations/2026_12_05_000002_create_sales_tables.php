<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sales with frozen names and prices (POS-07, PRE-06, docs/modelo-datos.md §3.3).
 * Manual and legacy columns are created now so the later modules need no
 * schema change; manual_folio_batch_id gets its FK with the manual pads module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('cash_session_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('folio_number')->nullable();
            $table->string('folio', 20)->unique();
            $table->boolean('is_manual')->default(false);
            $table->boolean('is_legacy')->default(false);
            $table->string('legacy_folio', 20)->nullable();
            $table->unsignedBigInteger('manual_folio_batch_id')->nullable();
            $table->foreignId('captured_by')->nullable()->constrained('users');
            $table->date('business_date');
            $table->dateTime('sold_at');
            $table->unsignedSmallInteger('items_count');
            $table->decimal('subtotal', 10, 2);
            $table->string('discount_type', 10)->default('none');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->decimal('discount_total', 10, 2)->default(0);
            $table->string('discount_reason')->nullable();
            $table->decimal('total', 10, 2);
            $table->string('payment_method', 10);
            $table->decimal('cash_amount', 10, 2);
            $table->decimal('card_amount', 10, 2);
            $table->decimal('cash_received', 10, 2)->nullable();
            $table->string('status', 10)->default('completed');
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason')->nullable();
            $table->char('idempotency_key', 36)->nullable()->unique();
            $table->timestamps();

            $table->unique(['branch_id', 'is_manual', 'folio_number']);
            $table->index(['branch_id', 'business_date', 'status']);
            $table->index(['cash_session_id', 'status']);
            $table->index(['user_id', 'sold_at']);
            $table->index('business_date');
            $table->index('is_legacy');
        });

        foreach ([
            'sales_folio_number_check' => 'folio_number IS NOT NULL OR is_legacy = 1',
            'sales_manual_check' => 'is_manual = 0 OR (manual_folio_batch_id IS NOT NULL AND captured_by IS NOT NULL)',
            'sales_manual_legacy_check' => 'is_manual = 0 OR is_legacy = 0',
            'sales_discount_type_check' => "discount_type IN ('none', 'percent', 'amount')",
            'sales_discount_reason_check' => "discount_type = 'none' OR discount_reason IS NOT NULL OR is_legacy = 1",
            'sales_amounts_check' => 'subtotal >= 0 AND discount_total >= 0 AND discount_total <= subtotal',
            'sales_total_check' => 'total = subtotal - discount_total',
            'sales_payment_method_check' => "payment_method IN ('cash', 'card', 'mixed')",
            'sales_payment_check' => 'cash_amount >= 0 AND card_amount >= 0 AND cash_amount + card_amount = total',
            'sales_cash_only_check' => "payment_method <> 'cash' OR card_amount = 0",
            'sales_card_only_check' => "payment_method <> 'card' OR cash_amount = 0",
            'sales_status_check' => "status IN ('completed', 'voided')",
            'sales_voided_check' => "status <> 'voided' OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL)",
        ] as $name => $check) {
            DB::statement("ALTER TABLE sales ADD CONSTRAINT {$name} CHECK ({$check})");
        }

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained();
            $table->unsignedTinyInteger('line_number');
            $table->foreignId('product_id')->constrained();
            $table->string('product_name', 80);
            $table->foreignId('size_id')->constrained();
            $table->string('size_name', 40);
            $table->string('topping_mode', 10);
            $table->unsignedTinyInteger('included_toppings');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('extras_total', 10, 2);
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount_amount', 10, 2);
            $table->decimal('total', 10, 2);
            $table->string('note')->nullable();
            $table->dateTime('created_at');

            $table->unique(['sale_id', 'line_number']);
            $table->index(['branch_id', 'created_at']);
        });

        DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_topping_mode_check CHECK (topping_mode IN ('none', 'sweet', 'healthy', 'mixed'))");
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_quantity_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_total_check CHECK (total = subtotal - discount_amount)');

        Schema::create('sale_item_toppings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topping_id')->nullable()->constrained();
            $table->string('topping_name', 80);
            $table->foreignId('topping_category_id')->constrained();
            $table->string('kind', 10);
            $table->decimal('unit_price', 10, 2);
            $table->dateTime('created_at');
        });

        DB::statement("ALTER TABLE sale_item_toppings ADD CONSTRAINT sale_item_toppings_kind_check CHECK (kind IN ('included', 'extra'))");
        DB::statement("ALTER TABLE sale_item_toppings ADD CONSTRAINT sale_item_toppings_price_check CHECK (kind = 'extra' OR unit_price = 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_item_toppings');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
