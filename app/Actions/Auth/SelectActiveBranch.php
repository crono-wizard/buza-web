<?php

namespace App\Actions\Auth;

use App\Models\Branch;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * AUT-04/AUT-05: makes a branch active (Venta mode). Staff only in their
 * assigned active branches; admins in any active one. Also records the branch
 * in the login_logs row of the current login (AUT-10).
 */
class SelectActiveBranch
{
    public const LOGIN_LOG_SESSION_KEY = 'login_log_id';

    public function __construct(private BranchContext $context) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $user, Branch $branch): void
    {
        if (! $user->canUseBranch($branch)) {
            throw new AuthorizationException('No puedes trabajar en esa sucursal.');
        }

        $this->context->set($branch);

        $loginLogId = session(self::LOGIN_LOG_SESSION_KEY);

        if ($loginLogId !== null) {
            // Raw update: login_logs has no updated_at.
            LoginLog::whereKey($loginLogId)->where('user_id', $user->id)->toBase()->update(['branch_id' => $branch->id]);
        }
    }
}
