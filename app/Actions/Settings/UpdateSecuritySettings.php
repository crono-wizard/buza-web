<?php

namespace App\Actions\Settings;

use App\Enums\ActivityAction;
use App\Services\Audit\ActivityLogger;
use App\Services\Settings\Settings;

/**
 * AUT-03, P-44: whether two-factor is required for admins (off by default).
 * Logged as admin_2fa_required: ActivityLogger drops every key containing
 * "two_factor" (two-factor secrets never reach the log).
 */
class UpdateSecuritySettings
{
    public function __construct(
        private Settings $settings,
        private ActivityLogger $activity,
    ) {}

    public function handle(bool $requireAdminTwoFactor): void
    {
        $before = ['admin_2fa_required' => $this->settings->requireAdminTwoFactor()];
        $this->settings->put(Settings::SECURITY_REQUIRE_ADMIN_TWO_FACTOR, $requireAdminTwoFactor);
        $changes = $this->activity->diff($before, ['admin_2fa_required' => $requireAdminTwoFactor]);

        if ($changes !== []) {
            $this->activity->log(ActivityAction::SecuritySettingsUpdated, null, $changes);
        }
    }
}
