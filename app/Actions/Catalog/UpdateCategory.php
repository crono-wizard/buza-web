<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Models\ProductCategory;
use App\Services\Audit\ActivityLogger;

/**
 * CAT-07: edits a category (name, order, active). Its kind never changes.
 * An inactive category hides its products in the POS.
 */
class UpdateCategory
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     */
    public function handle(ProductCategory $category, array $data): ProductCategory
    {
        $before = $this->activity->snapshot($category, $category->getFillable());
        $category->update($data);
        $changes = $this->activity->diff($before, $this->activity->snapshot($category, $category->getFillable()));

        if ($changes !== []) {
            $this->activity->log(ActivityAction::forCatalogUpdate('category', $changes), $category, $changes);
        }

        return $category;
    }
}
