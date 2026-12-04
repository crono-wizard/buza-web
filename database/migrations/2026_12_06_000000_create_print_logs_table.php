<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TIC-04: every print (original, copia de caja, reimpresión, corte) with user,
 * driver and date. manual_folio_batch_id arrives with the talonarios module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('driver', 10);
            $table->foreignId('sale_id')->nullable()->constrained();
            $table->foreignId('cash_session_id')->nullable()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->dateTime('created_at');

            $table->index('sale_id');
            $table->index('cash_session_id');
        });

        DB::statement("ALTER TABLE print_logs ADD CONSTRAINT print_logs_type_check CHECK (type IN ('customer', 'cash_copy', 'reprint', 'cash_report', 'manual_pad'))");
        DB::statement("ALTER TABLE print_logs ADD CONSTRAINT print_logs_driver_check CHECK (driver IN ('browser', 'rawbt', 'qztray', 'pdf'))");
        DB::statement('ALTER TABLE print_logs ADD CONSTRAINT print_logs_subject_check CHECK ((sale_id IS NOT NULL) + (cash_session_id IS NOT NULL) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('print_logs');
    }
};
