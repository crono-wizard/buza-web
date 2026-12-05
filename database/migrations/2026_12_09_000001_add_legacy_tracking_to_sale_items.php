<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MIG-01 (P-45): each imported line keeps the legacy id_ext (fecha_folio_linea,
 * 22 characters at most in buza.db; 64 leaves room) and a sha256 of its source
 * columns, so a new run skips it and reports a change instead of touching it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('legacy_id_ext', 64)->nullable()->unique()->after('note');
            $table->char('legacy_checksum', 64)->nullable()->after('legacy_id_ext');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropUnique(['legacy_id_ext']);
            $table->dropColumn(['legacy_id_ext', 'legacy_checksum']);
        });
    }
};
