<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * P-29: a login that skips the two-factor challenge with a trusted device is
     * logged as trusted_device_used (next to its success row).
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE login_logs DROP CONSTRAINT login_logs_event_check');
        DB::statement("ALTER TABLE login_logs ADD CONSTRAINT login_logs_event_check CHECK (event IN ('success', 'failed', 'locked', 'two_factor_failed', 'two_factor_reset', 'trusted_device_used', 'logout', 'password_reset'))");
    }

    /**
     * Fails if trusted_device_used rows exist: the audit log is never deleted to roll back.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE login_logs DROP CONSTRAINT login_logs_event_check');
        DB::statement("ALTER TABLE login_logs ADD CONSTRAINT login_logs_event_check CHECK (event IN ('success', 'failed', 'locked', 'two_factor_failed', 'two_factor_reset', 'logout', 'password_reset'))");
    }
};
