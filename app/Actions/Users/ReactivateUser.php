<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Models\User;
use App\Services\Audit\ActivityLogger;

/**
 * USR-03: reactivates a deactivated user. Their password, two-factor and
 * branches are unchanged.
 */
class ReactivateUser
{
    public function __construct(private ActivityLogger $activity) {}

    public function handle(User $user): void
    {
        $user->forceFill(['is_active' => true])->save();

        $this->activity->log(ActivityAction::UserReactivated, $user);
    }
}
