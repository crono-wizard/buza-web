<?php

namespace App\Actions\Catalog;

use App\Models\Topping;
use Illuminate\Support\Facades\DB;

/**
 * CAT-03: creates or updates a topping and its categories (one or both).
 */
class SaveTopping
{
    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     * @param  list<int>  $categoryIds  at least one
     */
    public function handle(Topping $topping, array $data, array $categoryIds): Topping
    {
        return DB::transaction(function () use ($topping, $data, $categoryIds) {
            $topping->fill($data)->save();
            $topping->categories()->sync($categoryIds);

            return $topping;
        });
    }
}
