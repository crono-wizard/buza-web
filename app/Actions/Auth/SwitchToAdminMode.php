<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * AUT-05: an admin leaves Venta mode and goes back to Administración (no branch).
 */
class SwitchToAdminMode
{
    public function __construct(private BranchContext $context) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $user): void
    {
        if (! $user->isAdmin()) {
            throw new AuthorizationException;
        }

        $this->context->clear();
    }
}
