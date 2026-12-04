<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * BIT-01: a user enabling or disabling their own two-factor goes through
 * Fortify's actions, not ours, so it is recorded from Fortify's events.
 * "Enabled" means confirmed: an unconfirmed secret does not protect anything.
 * Only when the authenticated user changes their own: an admin resetting
 * someone else's two-factor (or buza:reset-2fa) is already recorded by
 * ResetTwoFactor as user.two_factor_reset.
 */
class RecordOwnTwoFactorChanges
{
    public function __construct(private ActivityLogger $activity) {}

    public function handleConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->record(ActivityAction::UserTwoFactorEnabled, $event->user);
    }

    public function handleDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->record(ActivityAction::UserTwoFactorDisabled, $event->user);
    }

    private function record(ActivityAction $action, mixed $user): void
    {
        if ($user instanceof User && Auth::id() === $user->getKey()) {
            $this->activity->log($action, $user, user: $user);
        }
    }
}
