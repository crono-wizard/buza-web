<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MIG-06 (P-45): legacy sales belong to no cash session and never touch a
 * cash report. Every other sale still needs its session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable()->change();
        });

        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_cash_session_check CHECK (cash_session_id IS NOT NULL OR is_legacy = 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sales DROP CONSTRAINT sales_cash_session_check');

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable(false)->change();
        });
    }
};
