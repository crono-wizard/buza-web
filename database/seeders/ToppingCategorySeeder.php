<?php

namespace Database\Seeders;

use App\Models\ToppingCategory;
use Illuminate\Database\Seeder;

/**
 * CAT-04: the two fixed topping categories with their base extra price.
 * Required in every environment. Idempotent: existing rows are not touched.
 */
class ToppingCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['code' => ToppingCategory::SWEET, 'name' => 'Endulzados', 'extra_price' => '10.00', 'sort_order' => 1],
            ['code' => ToppingCategory::HEALTHY, 'name' => 'Sanísimos', 'extra_price' => '15.00', 'sort_order' => 2],
        ];

        foreach ($categories as $category) {
            $model = ToppingCategory::firstOrNew(['code' => $category['code']]);

            if (! $model->exists) {
                $model->forceFill($category)->save();
            }
        }
    }
}
