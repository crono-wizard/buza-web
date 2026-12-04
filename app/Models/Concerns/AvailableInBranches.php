<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * CAT-09 (P-42): a product or a size is sold in every branch (all_branches)
 * or only in the branches of its pivot (branch_product, branch_size).
 */
trait AvailableInBranches
{
    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function isAvailableIn(Branch $branch): bool
    {
        return $this->all_branches || $this->branches->contains('id', $branch->id);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function availableIn(Builder $query, Branch $branch): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('all_branches', true)
            ->orWhereHas('branches', fn (Builder $query) => $query->whereKey($branch->id)));
    }
}
