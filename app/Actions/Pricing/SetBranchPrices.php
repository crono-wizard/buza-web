<?php

namespace App\Actions\Pricing;

use App\Enums\ActivityAction;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Product;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use App\Services\Audit\ActivityLogger;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;

/**
 * PRE-03, PRE-08: saves the overrides of a branch (size × mode, extras and
 * fixed-price products). An empty value, or one equal to the base price, means
 * "use the base price" and removes the override, so the branch follows later
 * base changes. A product without base price is only sold where it has one.
 */
class SetBranchPrices
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array<int, ?string>  $sizePrices  override by size_price id
     * @param  array<int, ?string>  $extraPrices  override by category id
     * @param  array<int, ?string>  $productPrices  override by product id
     */
    public function handle(Branch $branch, array $sizePrices, array $extraPrices, array $productPrices = []): void
    {
        DB::transaction(function () use ($branch, $sizePrices, $extraPrices, $productPrices) {
            $before = $this->overrides($branch);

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

            foreach (Product::fixedPrice()->whereKey(array_keys($productPrices))->get() as $product) {
                $this->save(
                    BranchProductPrice::class,
                    ['branch_id' => $branch->id, 'product_id' => $product->id],
                    'price',
                    $product->money(),
                    $productPrices[$product->id],
                );
            }

            // Null = the branch uses the base price.
            $after = $this->overrides($branch);
            $labels = array_keys($before + $after);
            $changes = $this->activity->diff(
                array_merge(array_fill_keys($labels, null), $before),
                array_merge(array_fill_keys($labels, null), $after),
            );

            if ($changes !== []) {
                $this->activity->log(ActivityAction::BranchPricesUpdated, $branch, $changes);
            }
        });
    }

    /**
     * The branch's overrides, by label ("Chico · Mixto", "Extra Endulzados").
     *
     * @return array<string, string>
     */
    private function overrides(Branch $branch): array
    {
        $sizes = BranchSizePrice::with('sizePrice.size')->where('branch_id', $branch->id)->get()
            ->mapWithKeys(fn (BranchSizePrice $o) => [$o->sizePrice->label() => Money::of($o->price)->toDecimal()]);

        $extras = BranchToppingCategoryPrice::with('category')->where('branch_id', $branch->id)->get()
            ->mapWithKeys(fn (BranchToppingCategoryPrice $o) => ["Extra {$o->category->name}" => Money::of($o->extra_price)->toDecimal()]);

        $products = BranchProductPrice::with('product.category')->where('branch_id', $branch->id)->get()
            ->mapWithKeys(fn (BranchProductPrice $o) => ["{$o->product->category->name} · {$o->product->name}" => Money::of($o->price)->toDecimal()]);

        return [...$sizes->all(), ...$extras->all(), ...$products->all()];
    }

    /**
     * @param  class-string<BranchSizePrice|BranchToppingCategoryPrice|BranchProductPrice>  $model
     * @param  array<string, int>  $keys
     */
    private function save(string $model, array $keys, string $column, ?Money $base, ?string $value): void
    {
        if ($value === null || ($base !== null && Money::of($value)->equals($base))) {
            $model::where($keys)->delete();

            return;
        }

        $model::updateOrCreate($keys, [$column => Money::of($value)->toDecimal()]);
    }
}
