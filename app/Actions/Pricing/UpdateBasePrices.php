<?php

namespace App\Actions\Pricing;

use App\Enums\ActivityAction;
use App\Enums\ToppingMode;
use App\Models\Product;
use App\Models\Size;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use App\Services\Audit\ActivityLogger;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;

/**
 * PRE-01, PRE-02, PRE-07: saves the base matrix (price and included toppings
 * of every size × mode, and which modes each size is sold in: "Se vende",
 * P-42), the base extra price and name of each topping category, and the base
 * price of the fixed-price products (empty = "Sin precio").
 *
 * Unchecking "Se vende" deletes that size × mode price with its branch
 * overrides; sales keep their frozen prices (PRE-06). Unknown ids are ignored.
 */
class UpdateBasePrices
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array<int, array{sold?: bool, price: ?string, included_toppings: int}>  $sizePrices  by size_price id (sold defaults to true)
     * @param  array<int, array{name: string, extra_price: string}>  $categories  by topping category id
     * @param  array<int, ?string>  $productPrices  base price by product id (fixed-price products), null = none
     * @param  array<int, array<string, array{price: string, included_toppings: int}>>  $newSizePrices  modes a size starts being sold in, by size id and mode value
     */
    public function handle(array $sizePrices, array $categories, array $productPrices = [], array $newSizePrices = []): void
    {
        DB::transaction(function () use ($sizePrices, $categories, $productPrices, $newSizePrices) {
            $before = [];
            $after = [];

            foreach (SizePrice::with('size')->whereKey(array_keys($sizePrices))->get() as $sizePrice) {
                $row = $sizePrices[$sizePrice->id];
                $label = $sizePrice->label();
                $before[$label] = $this->sizePriceState($sizePrice);

                if (! ($row['sold'] ?? true)) {
                    $before[$label] = ['sold' => true, ...$before[$label]];
                    $sizePrice->delete();
                    $after[$label] = ['sold' => false];

                    continue;
                }

                $sizePrice->update([
                    'price' => $row['price'],
                    'included_toppings' => $sizePrice->topping_mode->allowsToppings() ? $row['included_toppings'] : 0,
                ]);
                $after[$label] = $this->sizePriceState($sizePrice);
            }

            foreach (Size::whereKey(array_keys($newSizePrices))->get() as $size) {
                foreach ($newSizePrices[$size->id] as $mode => $row) {
                    $mode = ToppingMode::from($mode);

                    if ($size->prices()->where('topping_mode', $mode)->exists()) {
                        continue;
                    }

                    $sizePrice = $size->prices()->create([
                        'topping_mode' => $mode,
                        'price' => $row['price'],
                        'included_toppings' => $mode->allowsToppings() ? $row['included_toppings'] : 0,
                    ])->setRelation('size', $size);

                    $before[$sizePrice->label()] = ['sold' => false];
                    $after[$sizePrice->label()] = ['sold' => true, ...$this->sizePriceState($sizePrice)];
                }
            }

            foreach (ToppingCategory::whereKey(array_keys($categories))->get() as $category) {
                $label = "Extra {$category->name}";
                $before[$label] = $this->categoryState($category);
                $category->update($categories[$category->id]);
                $after[$label] = $this->categoryState($category);
            }

            foreach (Product::fixedPrice()->with('category')->whereKey(array_keys($productPrices))->get() as $product) {
                $label = "{$product->category->name} · {$product->name}";
                $before[$label] = ['price' => $product->money()?->toDecimal()];
                $value = $productPrices[$product->id];
                $product->forceFill(['price' => $value === null ? null : Money::of($value)->toDecimal()])->save();
                $after[$label] = ['price' => $product->money()?->toDecimal()];
            }

            $changes = $this->activity->diff($before, $after);

            if ($changes !== []) {
                $this->activity->log(ActivityAction::BasePricesUpdated, null, $changes);
            }
        });
    }

    /**
     * @return array{price: string, included_toppings: int}
     */
    private function sizePriceState(SizePrice $sizePrice): array
    {
        return ['price' => $sizePrice->money()->toDecimal(), 'included_toppings' => (int) $sizePrice->included_toppings];
    }

    /**
     * @return array{name: string, extra_price: string}
     */
    private function categoryState(ToppingCategory $category): array
    {
        return ['name' => $category->name, 'extra_price' => $category->money()->toDecimal()];
    }
}
