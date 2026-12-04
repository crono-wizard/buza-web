<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Auth\TrustedDevices;
use App\Services\Users\AdminGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AUT-09: deactivate a user, invalidate all of their open sessions and revoke
 * their trusted devices (P-29).
 * Never the last active admin (USR-03). Not oneself: UserPolicy.
 */
class DeactivateUser
{
    public function __construct(
        private TrustedDevices $trustedDevices,
        private AdminGuard $adminGuard,
        private ActivityLogger $activity,
    ) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->adminGuard->ensureAnotherActiveAdmin($user);

            $user->forceFill([
                'is_active' => false,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $this->trustedDevices->revokeAll($user);

            $this->activity->log(ActivityAction::UserDeactivated, $user);
        });
    }
}
