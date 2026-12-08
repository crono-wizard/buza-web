<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * P-48: the migration only widens the CHECK of print_logs.type with
 * "cash_copy_skipped"; rolling back fails while skipped copies exist.
 */

afterEach(function () {
    Artisan::call('migrate:fresh');
});

it('rolls back and migrates again, and refuses to roll back while skipped copies exist', function () {
    Artisan::call('migrate:fresh');
    $pos = posSetup();
    openCash($pos->staff, $pos->branch);
    $sale = fullSale($pos);
    $skippedCopyRow = fn (string $type = 'cash_copy_skipped') => ['type' => $type, 'driver' => 'rawbt', 'sale_id' => $sale->id, 'user_id' => $pos->staff->id, 'created_at' => now()];

    expect(Artisan::call('migrate:rollback', ['--step' => 1]))->toBe(0)
        ->and(fn () => DB::table('print_logs')->insert($skippedCopyRow()))->toThrow(QueryException::class);

    expect(Artisan::call('migrate'))->toBe(0);
    DB::table('print_logs')->insert($skippedCopyRow());

    expect(fn () => Artisan::call('migrate:rollback', ['--step' => 1]))->toThrow(RuntimeException::class, 'hay copias de caja omitidas')
        ->and(DB::table('print_logs')->where('type', 'cash_copy_skipped')->count())->toBe(1)
        ->and(fn () => DB::table('print_logs')->insert($skippedCopyRow('cash_copy_lost')))->toThrow(QueryException::class);
});
