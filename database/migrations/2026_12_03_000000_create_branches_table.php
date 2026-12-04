<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Branches (SUC-01..04, docs/modelo-datos.md §3.1).
     */
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->char('code', 3)->unique();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('address', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->json('opening_hours')->nullable();
            $table->string('map_url', 500)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('last_folio_number')->default(0);
            $table->string('manual_folio_series', 10)->unique();
            $table->unsignedInteger('last_manual_folio_number')->default(0);
            $table->unsignedTinyInteger('ticket_paper_width')->default(58);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_website')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        DB::statement("ALTER TABLE branches ADD CONSTRAINT branches_code_check CHECK (code REGEXP BINARY '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE branches ADD CONSTRAINT branches_ticket_paper_width_check CHECK (ticket_paper_width IN (58, 80))');
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
