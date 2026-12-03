<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\Auth\TrustedDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AUT-09: deactivate a user, invalidate all of their open sessions and revoke
 * their trusted devices (P-29).
 * Authorization (admin only, not oneself) belongs to the users module.
 */
class DeactivateUser
{
    public function __construct(private TrustedDevices $trustedDevices) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill([
                'is_active' => false,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();

            $this->trustedDevices->revokeAll($user);
        });
    }
}
