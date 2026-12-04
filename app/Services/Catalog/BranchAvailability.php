<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Size;

/**
 * CAT-09: where a product or a size is sold. "All branches" also covers
 * branches created later; otherwise only the listed ones.
 */
class BranchAvailability
{
    /**
     * @param  array{all_branches: bool, branch_ids: list<int>}  $availability
     */
    public function sync(Product|Size $item, array $availability): void
    {
        $item->forceFill(['all_branches' => $availability['all_branches']])->save();
        $item->branches()->sync($availability['all_branches'] ? [] : $availability['branch_ids']);
        $item->unsetRelation('branches');
    }

    /**
     * For the activity log: "all" or the branch names.
     *
     * @return array{all_branches: bool, branches: list<string>}
     */
    public function state(Product|Size $item): array
    {
        return [
            'all_branches' => (bool) $item->all_branches,
            'branches' => $item->all_branches ? [] : $item->branches()->orderBy('name')->pluck('name')->all(),
        ];
    }
}
