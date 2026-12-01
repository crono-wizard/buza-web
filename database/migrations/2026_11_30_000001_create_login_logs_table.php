<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Login audit log (AUT-10). branch_id is added with the branches module.
     */
    public function up(): void
    {
        Schema::create('login_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('username', 50);
            $table->string('event', 20);
            $table->string('ip', 45);
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
            $table->index(['ip', 'created_at']);
        });

        DB::statement("ALTER TABLE login_logs ADD CONSTRAINT login_logs_event_check CHECK (event IN ('success', 'failed', 'locked', 'two_factor_failed', 'logout', 'password_reset'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
    }
};
