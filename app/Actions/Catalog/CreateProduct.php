<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Audit\ActivityLogger;
use App\Services\Catalog\BranchAvailability;
use App\Support\UniqueSlug;
use Illuminate\Support\Facades\DB;

/**
 * CAT-01, CAT-08: creates a product of a category with a unique slug for the
 * public site, and the branches where it is sold (CAT-09). Without price: a
 * fixed-price product is "Sin precio" until it gets one in /admin/precios.
 */
class CreateProduct
{
    public function __construct(
        private ActivityLogger $activity,
        private BranchAvailability $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated ProductRequest::productData()
     * @param  array{all_branches: bool, branch_ids: list<int>}|null  $availability  null = all branches
     */
    public function handle(array $data, ?ProductCategory $category = null, ?array $availability = null): Product
    {
        $category ??= ProductCategory::iceCream();

        return DB::transaction(function () use ($data, $category, $availability) {
            $product = new Product($data);
            $product->forceFill([
                'slug' => UniqueSlug::for(Product::class, $data['name'], 'producto'),
                'category_id' => $category->id,
            ])->save();

            $this->availability->sync($product, $availability ?? ['all_branches' => true, 'branch_ids' => []]);

            $this->activity->log(ActivityAction::ProductCreated, $product, [
                ...$this->activity->snapshot($product, $product->getFillable()),
                'category' => $category->name,
                ...$this->availability->state($product),
            ]);

            return $product;
        });
    }
}
