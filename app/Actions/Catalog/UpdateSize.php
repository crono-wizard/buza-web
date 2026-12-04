<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Models\Size;
use App\Services\Audit\ActivityLogger;
use App\Services\Catalog\BranchAvailability;
use Illuminate\Support\Facades\DB;

/**
 * CAT-02, CAT-09: edits a size (name, order, active) and the branches where it
 * is sold. Its prices and the modes it is sold in are edited in the price
 * matrix (UpdateBasePrices).
 */
class UpdateSize
{
    public function __construct(
        private ActivityLogger $activity,
        private BranchAvailability $availability,
    ) {}

    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     * @param  array{all_branches: bool, branch_ids: list<int>}|null  $availability  null = unchanged
     */
    public function handle(Size $size, array $data, ?array $availability = null): Size
    {
        return DB::transaction(function () use ($size, $data, $availability) {
            $before = $this->activity->snapshot($size, $size->getFillable());
            $where = $this->availability->state($size);

            $size->update($data);
            $changes = $this->activity->diff($before, $this->activity->snapshot($size, $size->getFillable()));

            if ($changes !== []) {
                $this->activity->log(ActivityAction::forCatalogUpdate('size', $changes), $size, $changes);
            }

            if ($availability !== null) {
                $this->availability->sync($size, $availability);
                $moved = $this->activity->diff($where, $this->availability->state($size));

                if ($moved !== []) {
                    $this->activity->log(ActivityAction::SizeAvailabilityUpdated, $size, $moved);
                }
            }

            return $size;
        });
    }
}
