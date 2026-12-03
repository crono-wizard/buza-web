<?php

namespace App\Policies;

use App\Models\TrustedDevice;
use App\Models\User;

class TrustedDevicePolicy
{
    /** Each user revokes only their own trusted devices (P-29). */
    public function delete(User $user, TrustedDevice $device): bool
    {
        return $device->user_id === $user->id;
    }
}
