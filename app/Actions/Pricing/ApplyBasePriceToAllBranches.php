<?php

namespace App\Actions\Pricing;

use App\Enums\ActivityAction;
use App\Models\BranchProductPrice;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Product;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * PRE-05: every branch goes back to the base price, removing the overrides of
 * one size × mode price, of one extra price, of one fixed-price product
 * (PRE-08), or of everything (all null). A product without base price is
 * refused: its branches would be left without price. "Everything" keeps the
 * overrides of those products for the same reason.
 */
class ApplyBasePriceToAllBranches
{
    public function __construct(private ActivityLogger $activity) {}

    /** @return int overrides removed */
    public function handle(?SizePrice $sizePrice = null, ?ToppingCategory $category = null, ?Product $product = null): int
    {
        if ($product !== null && $product->price === null) {
            throw ValidationException::withMessages([
                'product_id' => "{$product->name} no tiene precio base: captúralo antes de aplicarlo a todas las sucursales.",
            ]);
        }

        return DB::transaction(function () use ($sizePrice, $category, $product) {
            [$removed, $target] = match (true) {
                $sizePrice !== null => [BranchSizePrice::where('size_price_id', $sizePrice->id)->delete(), $sizePrice->label()],
                $category !== null => [BranchToppingCategoryPrice::where('topping_category_id', $category->id)->delete(), "Extra {$category->name}"],
                $product !== null => [BranchProductPrice::where('product_id', $product->id)->delete(), "{$product->category->name} · {$product->name}"],
                default => [
                    BranchSizePrice::query()->delete()
                    + BranchToppingCategoryPrice::query()->delete()
                    + BranchProductPrice::whereIn('product_id', Product::whereNotNull('price')->select('id'))->delete(),
                    'Todos los precios',
                ],
            };

            $this->activity->log(ActivityAction::BasePriceApplied, null, ['price' => $target, 'overrides_removed' => $removed]);

            return $removed;
        });
    }
}
