<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Models\Scopes\BranchScope;
use App\Services\Branches\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For models with branch_id (sales, cash sessions, ...): reads are limited to
 * the active branch (BranchScope) and new rows get the active branch_id. Writing
 * to another branch, or with no active branch, is a programming error.
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function ($model) {
            $branchId = app(BranchContext::class)->branchId();

            if ($branchId === null) {
                throw new LogicException('No active branch: cannot create a '.class_basename($model).'.');
            }

            if ($model->branch_id !== null && (int) $model->branch_id !== $branchId) {
                throw new LogicException('Cannot create a '.class_basename($model).' in a branch other than the active one.');
            }

            $model->branch_id = $branchId;
        });
    }

    /**
     * Explicit cross-branch read for the administration (admin in
     * Administración mode, reports): never used for operation screens.
     *
     * @return Builder<static>
     */
    public static function acrossBranches(): Builder
    {
        return static::withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
