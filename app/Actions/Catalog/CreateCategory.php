<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Enums\CategoryKind;
use App\Models\ProductCategory;
use App\Services\Audit\ActivityLogger;

/**
 * CAT-07: creates a category. Always fixed-price: Helados is the only ice
 * cream category and comes from the migration.
 */
class CreateCategory
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     */
    public function handle(array $data): ProductCategory
    {
        $category = new ProductCategory($data);
        $category->forceFill(['kind' => CategoryKind::Fixed])->save();

        $this->activity->log(ActivityAction::CategoryCreated, $category, $this->activity->snapshot($category, ['name', 'kind', 'sort_order', 'is_active']));

        return $category;
    }
}
