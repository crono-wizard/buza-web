<?php

namespace App\Actions\Settings;

use App\Enums\ActivityAction;
use App\Services\Audit\ActivityLogger;
use App\Services\Settings\Settings;

/**
 * POS-05: saves the staff discount cap (null = no cap).
 */
class UpdatePosSettings
{
    public function __construct(
        private Settings $settings,
        private ActivityLogger $activity,
    ) {}

    public function handle(?int $discountMaxPercent): void
    {
        $before = ['discount_max_percent' => $this->settings->discountMaxPercent()];
        $this->settings->put(Settings::POS_DISCOUNT_MAX_PERCENT, $discountMaxPercent);
        $changes = $this->activity->diff($before, ['discount_max_percent' => $discountMaxPercent]);

        if ($changes !== []) {
            $this->activity->log(ActivityAction::PosSettingsUpdated, null, $changes);
        }
    }
}
