<?php

namespace App\Services\CashSessions;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\User;

/**
 * The open session of the scope (POS-01, POS-11): the admin in Venta uses the
 * same session as the staff of the branch.
 */
class CurrentCashSession
{
    public function __construct(private CashSessionScope $scope) {}

    public function find(Branch $branch, User $user, bool $lock = false): ?CashSession
    {
        return CashSession::acrossBranches()
            ->where('branch_id', $branch->id)
            ->where('open_scope_key', $this->scope->key($branch, $user))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /** Today's session of the scope, open or closed (CAJ-03). */
    public function today(Branch $branch, User $user): ?CashSession
    {
        return CashSession::acrossBranches()
            ->where('branch_id', $branch->id)
            ->where('scope_key', $this->scope->key($branch, $user))
            ->whereDate('business_date', $this->scope->businessDate(now()->toImmutable()))
            ->first();
    }
}
