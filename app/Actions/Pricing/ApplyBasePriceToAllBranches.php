<?php

namespace App\Actions\Pricing;

use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use Illuminate\Support\Facades\DB;

/**
 * PRE-05: every branch goes back to the base price, removing the overrides of
 * one size × mode price, of one extra price, or of everything (both null).
 */
class ApplyBasePriceToAllBranches
{
    /** @return int overrides removed */
    public function handle(?SizePrice $sizePrice = null, ?ToppingCategory $category = null): int
    {
        return DB::transaction(function () use ($sizePrice, $category) {
            if ($sizePrice !== null) {
                return BranchSizePrice::where('size_price_id', $sizePrice->id)->delete();
            }

            if ($category !== null) {
                return BranchToppingCategoryPrice::where('topping_category_id', $category->id)->delete();
            }

            return BranchSizePrice::query()->delete() + BranchToppingCategoryPrice::query()->delete();
        });
    }
}
