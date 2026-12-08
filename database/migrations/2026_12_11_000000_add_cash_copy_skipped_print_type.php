<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * P-48: with the pause between ticket and copia de caja, the cashier may skip
 * the copy; that is recorded as print type "cash_copy_skipped".
 *
 * Only the CHECK changes. Rolling back fails while skipped copies exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE print_logs DROP CONSTRAINT print_logs_type_check');
        DB::statement("ALTER TABLE print_logs ADD CONSTRAINT print_logs_type_check CHECK (type IN ('customer', 'cash_copy', 'cash_copy_skipped', 'reprint', 'cash_report', 'manual_pad'))");
    }

    public function down(): void
    {
        if (DB::table('print_logs')->where('type', 'cash_copy_skipped')->exists()) {
            throw new RuntimeException('No se puede revertir: hay copias de caja omitidas registradas (P-48).');
        }

        DB::statement('ALTER TABLE print_logs DROP CONSTRAINT print_logs_type_check');
        DB::statement("ALTER TABLE print_logs ADD CONSTRAINT print_logs_type_check CHECK (type IN ('customer', 'cash_copy', 'reprint', 'cash_report', 'manual_pad'))");
    }
};
