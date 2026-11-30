<?php

use Illuminate\Support\Facades\DB;

it('connects to the MariaDB test database', function () {
    expect(DB::connection()->getDriverName())->toBe('mariadb')
        ->and(DB::connection()->getDatabaseName())->toBe('buza_test');
});
