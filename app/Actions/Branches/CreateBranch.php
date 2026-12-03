<?php

namespace App\Actions\Branches;

use App\Models\Branch;
use App\Support\UniqueSlug;

/**
 * SUC-01: creates a branch with a unique slug taken from its name. The slug is
 * not edited afterwards so the public site URLs stay stable.
 */
class CreateBranch
{
    /**
     * @param  array<string, mixed>  $data  validated BranchRequest data
     */
    public function handle(array $data): Branch
    {
        $branch = new Branch($data);
        $branch->forceFill(['slug' => UniqueSlug::for(Branch::class, $data['name'], 'sucursal')])->save();

        return $branch;
    }
}
