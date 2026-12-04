<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Audit\ActivityLogger;
use App\Services\Catalog\BranchAvailability;
use Illuminate\Support\Facades\DB;

/**
 * CAT-01, CAT-08: edits a product, including activating or deactivating it
 * and moving it to another category of the same kind. The slug never changes
 * (public site URLs). The branches where it is sold (CAT-09) are a separate
 * entry of the activity log.
 */
class UpdateProduct
{
    public function __construct(
        private ActivityLogger $activity,
        private BranchAvailability $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated ProductRequest::productData()
     * @param  array{all_branches: bool, branch_ids: list<int>}|null  $availability  null = unchanged
     */
    public function handle(Product $product, array $data, ?ProductCategory $category = null, ?array $availability = null): Product
    {
        return DB::transaction(function () use ($product, $data, $category, $availability) {
            $before = $this->state($product);
            $where = $this->availability->state($product);

            $product->fill($data);
            if ($category !== null) {
                $product->category()->associate($category);
            }
            $product->save();

            $changes = $this->activity->diff($before, $this->state($product->load('category')));
            if ($changes !== []) {
                $this->activity->log(ActivityAction::forCatalogUpdate('product', $changes), $product, $changes);
            }

            if ($availability !== null) {
                $this->availability->sync($product, $availability);
                $moved = $this->activity->diff($where, $this->availability->state($product));

                if ($moved !== []) {
                    $this->activity->log(ActivityAction::ProductAvailabilityUpdated, $product, $moved);
                }
            }

            return $product;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Product $product): array
    {
        return [...$this->activity->snapshot($product, $product->getFillable()), 'category' => $product->category->name];
    }
}
