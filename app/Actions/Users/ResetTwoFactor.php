<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Enums\LoginEvent;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\TrustedDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Removes a user's two-factor authentication (secret, recovery codes and
 * confirmation), closes their sessions and logs two_factor_reset.
 *
 * Used by buza:reset-2fa (lost phone and recovery codes) and, later, by an
 * admin resetting another user's two-factor (USR-04). An admin is sent back
 * to the setup screen at the next login (RequireTwoFactorForAdmins).
 */
class ResetTwoFactor
{
    public function __construct(
        private DisableTwoFactorAuthentication $disable,
        private LoginLogger $logger,
        private TrustedDevices $trustedDevices,
        private ActivityLogger $activity,
    ) {}

    public function handle(User $user, string $source, ?string $ip = null): void
    {
        DB::transaction(function () use ($user, $source, $ip) {
            ($this->disable)($user);

            // Explicit: the disable event only fires when there was a secret.
            $this->trustedDevices->revokeAll($user);

            $user->forceFill(['remember_token' => Str::random(60)])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $this->logger->record(LoginEvent::TwoFactorReset, $user, null, $ip, $source);
            $this->activity->log(ActivityAction::UserTwoFactorReset, $user, ['source' => $source]);
        });
    }
}
