<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Immutable history of the totals of a session (CAJ-03, CAJ-11): adjustments
 * of a closed session (void after close, manual sale) and closings replaced by
 * a reopening. Insert only; never purged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_session_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained();
            $table->string('reason', 20);
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->dateTime('superseded_closed_at')->nullable();
            $table->foreignId('superseded_closed_by')->nullable()->constrained('users');
            $table->decimal('counted_cash', 12, 2)->nullable();
            foreach (['sales_count', 'items_count', 'voided_count', 'manual_sales_count'] as $column) {
                $table->unsignedInteger($column);
            }
            foreach (['gross_total', 'discount_total', 'net_total', 'extras_total', 'cash_total', 'card_total',
                'withdrawals_total', 'expenses_total', 'expected_cash'] as $column) {
                $table->decimal($column, 12, 2);
            }
            $table->decimal('cash_difference', 12, 2)->nullable();
            $table->json('summary');
            $table->dateTime('created_at');

            $table->index(['cash_session_id', 'created_at']);
        });

        DB::statement("ALTER TABLE cash_session_adjustments ADD CONSTRAINT cash_session_adjustments_reason_check CHECK (reason IN ('manual_sale', 'void_after_close', 'reopened'))");
        DB::statement("ALTER TABLE cash_session_adjustments ADD CONSTRAINT cash_session_adjustments_sale_check CHECK ((reason = 'reopened') = (sale_id IS NULL))");
        DB::statement("ALTER TABLE cash_session_adjustments ADD CONSTRAINT cash_session_adjustments_adjustment_check CHECK (reason = 'reopened' OR (superseded_closed_at IS NULL AND superseded_closed_by IS NULL AND counted_cash IS NULL))");
        DB::statement("ALTER TABLE cash_session_adjustments ADD CONSTRAINT cash_session_adjustments_reopened_check CHECK (reason <> 'reopened' OR (superseded_closed_at IS NOT NULL AND superseded_closed_by IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_session_adjustments');
    }
};
