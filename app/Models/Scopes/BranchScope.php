<?php

namespace App\Models\Scopes;

use App\Services\Branches\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Rows of the active branch only (RNF-13). Without an active branch it returns
 * nothing: it fails closed. Administration queries opt out explicitly with
 * withoutGlobalScope(BranchScope::class) and apply their own branch filter.
 */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $branchId = app(BranchContext::class)->branchId();

        if ($branchId === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('branch_id'), $branchId);
    }
}
