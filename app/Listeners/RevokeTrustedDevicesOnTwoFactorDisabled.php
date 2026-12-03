<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Auth\TrustedDevices;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/**
 * P-29: disabling two-factor (own screen or DisableTwoFactorAuthentication from
 * any caller) revokes the user's trusted devices.
 */
class RevokeTrustedDevicesOnTwoFactorDisabled
{
    public function __construct(private TrustedDevices $trustedDevices) {}

    public function handle(TwoFactorAuthenticationDisabled $event): void
    {
        if ($event->user instanceof User) {
            $this->trustedDevices->revokeAll($event->user);
        }
    }
}
