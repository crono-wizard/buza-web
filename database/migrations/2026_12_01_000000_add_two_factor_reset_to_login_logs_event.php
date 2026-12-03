<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * AUT-03: a two-factor reset (buza:reset-2fa, later USR-04) is logged as two_factor_reset.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE login_logs DROP CONSTRAINT login_logs_event_check');
        DB::statement("ALTER TABLE login_logs ADD CONSTRAINT login_logs_event_check CHECK (event IN ('success', 'failed', 'locked', 'two_factor_failed', 'two_factor_reset', 'logout', 'password_reset'))");
    }

    /**
     * Fails if two_factor_reset rows exist: the audit log is never deleted to roll back.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE login_logs DROP CONSTRAINT login_logs_event_check');
        DB::statement("ALTER TABLE login_logs ADD CONSTRAINT login_logs_event_check CHECK (event IN ('success', 'failed', 'locked', 'two_factor_failed', 'logout', 'password_reset'))");
    }
};
