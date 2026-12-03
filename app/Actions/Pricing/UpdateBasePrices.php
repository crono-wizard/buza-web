<?php

namespace App\Actions\Pricing;

use App\Models\SizePrice;
use App\Models\ToppingCategory;
use Illuminate\Support\Facades\DB;

/**
 * PRE-01, PRE-02: saves the base matrix (price and included toppings of every
 * size × mode) and the base extra price and name of each topping category.
 * Branch overrides are kept (PRE-03); sales keep their frozen prices (PRE-06).
 */
class UpdateBasePrices
{
    /**
     * @param  array<int, array{price: string, included_toppings: int}>  $sizePrices  by size_price id
     * @param  array<int, array{name: string, extra_price: string}>  $categories  by category id
     */
    public function handle(array $sizePrices, array $categories): void
    {
        DB::transaction(function () use ($sizePrices, $categories) {
            foreach (SizePrice::whereKey(array_keys($sizePrices))->get() as $sizePrice) {
                $row = $sizePrices[$sizePrice->id];

                $sizePrice->update([
                    'price' => $row['price'],
                    'included_toppings' => $sizePrice->topping_mode->allowsToppings() ? $row['included_toppings'] : 0,
                ]);
            }

            foreach (ToppingCategory::whereKey(array_keys($categories))->get() as $category) {
                $category->update($categories[$category->id]);
            }
        });
    }
}
