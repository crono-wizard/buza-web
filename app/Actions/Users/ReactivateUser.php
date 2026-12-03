<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * USR-03: reactivates a deactivated user. Their password, two-factor and
 * branches are unchanged.
 */
class ReactivateUser
{
    public function handle(User $user): void
    {
        $user->forceFill(['is_active' => true])->save();
    }
}
