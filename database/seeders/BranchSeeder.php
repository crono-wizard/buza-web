<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

/**
 * SUC-04: initial branches. Idempotent (by code): safe to run again on a server.
 * php artisan db:seed --class=BranchSeeder --force
 */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branches = [
            ['code' => 'PAD', 'name' => 'Pádel', 'slug' => 'padel', 'sort_order' => 1],
            ['code' => 'REF', 'name' => 'Reforma', 'slug' => 'reforma', 'sort_order' => 2],
        ];

        foreach ($branches as $branch) {
            $model = Branch::firstOrNew(['code' => $branch['code']]);

            if (! $model->exists) {
                $model->fill([
                    'name' => $branch['name'],
                    'manual_folio_series' => $branch['code'].'-M',
                    'ticket_paper_width' => 58,
                    'sort_order' => $branch['sort_order'],
                    'is_active' => true,
                    'show_on_website' => true,
                ]);
                $model->forceFill(['slug' => $branch['slug']])->save();
            }
        }
    }
}
