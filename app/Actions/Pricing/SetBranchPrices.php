<?php

namespace App\Actions\Pricing;

use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;

/**
 * PRE-03: saves the overrides of a branch. An empty value, or one equal to the
 * base price, means "use the base price" and removes the override, so the
 * branch follows later base changes.
 */
class SetBranchPrices
{
    /**
     * @param  array<int, ?string>  $sizePrices  override by size_price id
     * @param  array<int, ?string>  $extraPrices  override by category id
     */
    public function handle(Branch $branch, array $sizePrices, array $extraPrices): void
    {
        DB::transaction(function () use ($branch, $sizePrices, $extraPrices) {
            foreach (SizePrice::whereKey(array_keys($sizePrices))->get() as $sizePrice) {
                $this->save(
                    BranchSizePrice::class,
                    ['branch_id' => $branch->id, 'size_price_id' => $sizePrice->id],
                    'price',
                    $sizePrice->money(),
                    $sizePrices[$sizePrice->id],
                );
            }

            foreach (ToppingCategory::whereKey(array_keys($extraPrices))->get() as $category) {
                $this->save(
                    BranchToppingCategoryPrice::class,
                    ['branch_id' => $branch->id, 'topping_category_id' => $category->id],
                    'extra_price',
                    $category->money(),
                    $extraPrices[$category->id],
                );
            }
        });
    }

    /**
     * @param  class-string<BranchSizePrice|BranchToppingCategoryPrice>  $model
     * @param  array<string, int>  $keys
     */
    private function save(string $model, array $keys, string $column, Money $base, ?string $value): void
    {
        if ($value === null || Money::of($value)->equals($base)) {
            $model::where($keys)->delete();

            return;
        }

        $model::updateOrCreate($keys, [$column => Money::of($value)->toDecimal()]);
    }
}
