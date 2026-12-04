<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * No users: there are no default credentials in any environment
     * (docs/modelo-datos.md §7). The first admin is created with
     * `php artisan buza:create-admin`.
     */
    public function run(): void
    {
        $this->call([BranchSeeder::class, CatalogSeeder::class]);
    }
}
