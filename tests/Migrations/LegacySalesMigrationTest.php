<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * P-45: the legacy sales migrations (sales without cash session only if legacy,
 * legacy line ids) roll back and migrate again.
 */

afterEach(function () {
    Artisan::call('migrate:fresh');
});

it('rolls back and migrates again', function () {
    Artisan::call('migrate:fresh');

    expect(Artisan::call('migrate:rollback', ['--step' => 2]))->toBe(0)
        ->and(Schema::hasColumn('sale_items', 'legacy_id_ext'))->toBeFalse()
        ->and(Schema::hasColumn('sale_items', 'legacy_checksum'))->toBeFalse()
        ->and(collect(DB::select("SHOW COLUMNS FROM sales WHERE Field = 'cash_session_id'"))->first()->Null)->toBe('NO');

    expect(Artisan::call('migrate'))->toBe(0)
        ->and(Schema::hasColumns('sale_items', ['legacy_id_ext', 'legacy_checksum']))->toBeTrue()
        ->and(collect(DB::select("SHOW COLUMNS FROM sales WHERE Field = 'cash_session_id'"))->first()->Null)->toBe('YES');
});
