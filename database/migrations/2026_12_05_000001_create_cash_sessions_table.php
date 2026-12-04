<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cash sessions and cash movements (CAJ-01..10, docs/modelo-datos.md §3.3).
 * open_scope_key is only set while the session is open: UNIQUE on it means one
 * open session per scope key (CAJ-02); UNIQUE(scope_key, business_date) means
 * one session per scope per business day (CAJ-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->string('scope_key', 64);
            $table->string('open_scope_key', 64)->nullable()->storedAs('IF(closed_at IS NULL, scope_key, NULL)')->unique();
            $table->string('origin', 20)->default('pos');
            $table->date('business_date');
            $table->foreignId('opened_by')->constrained('users');
            $table->dateTime('opened_at');
            $table->decimal('opening_float', 10, 2);
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedInteger('sales_count')->nullable();
            $table->unsignedInteger('items_count')->nullable();
            $table->unsignedInteger('voided_count')->nullable();
            $table->unsignedInteger('manual_sales_count')->nullable();
            foreach (['gross_total', 'discount_total', 'net_total', 'extras_total', 'cash_total', 'card_total',
                'withdrawals_total', 'expenses_total', 'expected_cash', 'counted_cash', 'cash_difference'] as $column) {
                $table->decimal($column, 12, 2)->nullable();
            }
            $table->json('summary')->nullable();
            $table->dateTime('last_adjusted_at')->nullable();
            $table->dateTime('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users');
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['scope_key', 'business_date']);
            $table->index(['branch_id', 'business_date']);
        });

        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_origin_check CHECK (origin IN ('pos', 'manual_capture', 'legacy'))");
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_float_check CHECK (opening_float >= 0)');
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_closed_after_check CHECK (closed_at IS NULL OR closed_at >= opened_at)');
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_closed_by_check CHECK ((closed_at IS NULL) = (closed_by IS NULL))');
        DB::statement("ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_origin_closed_check CHECK (origin = 'pos' OR closed_at IS NOT NULL)");

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->constrained();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('type', 12);
            $table->decimal('amount', 10, 2);
            $table->string('reason');
            $table->dateTime('moved_at');
            $table->dateTime('created_at');

            $table->index(['branch_id', 'moved_at']);
        });

        DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_type_check CHECK (type IN ('withdrawal', 'expense'))");
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
