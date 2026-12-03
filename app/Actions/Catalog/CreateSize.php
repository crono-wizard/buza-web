<?php

namespace App\Actions\Catalog;

use App\Enums\ToppingMode;
use App\Models\Size;
use Illuminate\Support\Facades\DB;

/**
 * CAT-02 / PRE-01: creates a size with its base price for every topping mode,
 * so the matrix is always complete. "Sin toppings" never includes toppings.
 */
class CreateSize
{
    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     * @param  array<string, array{price: string, included_toppings: int}>  $prices  by topping mode value
     */
    public function handle(array $data, array $prices): Size
    {
        return DB::transaction(function () use ($data, $prices) {
            $size = Size::create($data);

            foreach (ToppingMode::cases() as $mode) {
                $size->prices()->create([
                    'topping_mode' => $mode,
                    'price' => $prices[$mode->value]['price'],
                    'included_toppings' => $mode->allowsToppings() ? $prices[$mode->value]['included_toppings'] : 0,
                ]);
            }

            return $size;
        });
    }
}
