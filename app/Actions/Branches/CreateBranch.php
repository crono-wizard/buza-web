<?php

namespace App\Actions\Branches;

use App\Enums\ActivityAction;
use App\Models\Branch;
use App\Services\Audit\ActivityLogger;
use App\Support\UniqueSlug;

/**
 * SUC-01: creates a branch with a unique slug taken from its name. The slug is
 * not edited afterwards so the public site URLs stay stable.
 */
class CreateBranch
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $data  validated BranchRequest data
     */
    public function handle(array $data): Branch
    {
        $branch = new Branch($data);
        $branch->forceFill(['slug' => UniqueSlug::for(Branch::class, $data['name'], 'sucursal')])->save();

        $this->activity->log(ActivityAction::BranchCreated, $branch, $this->activity->snapshot($branch, [...$branch->getFillable(), 'slug']));

        return $branch;
    }
}
