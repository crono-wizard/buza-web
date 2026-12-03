<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * P-30: with no password recovery by email (P-14), the email is optional for
     * admins too.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_admin_email_check');
    }

    /**
     * Fails if an admin without email exists: give them one before rolling back.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_admin_email_check CHECK (role <> 'admin' OR email IS NOT NULL)");
    }
};
