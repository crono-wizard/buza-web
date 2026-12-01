<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against the MariaDB test database (buza_test) and are
| wrapped in a transaction by RefreshDatabase. Unit tests use the plain
| PHPUnit test case and must not touch the database.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function gestion(string $path): string
{
    return 'http://'.config('buza.domains.gestion').$path;
}
