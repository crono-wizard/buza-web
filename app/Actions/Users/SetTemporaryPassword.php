<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\Auth\TrustedDevices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * AUT-08: replaces the password with a random temporary one that must be changed
 * at the next login. The plain password is returned once to be handed over.
 */
class SetTemporaryPassword
{
    public const LENGTH = 14;

    public function __construct(private TrustedDevices $trustedDevices) {}

    public function handle(User $user): string
    {
        // Letters and digits only: it is read aloud or typed on a tablet.
        $password = Str::password(self::LENGTH, symbols: false);

        DB::transaction(function () use ($user, $password) {
            $user->forceFill([
                'password' => $password,
                'must_change_password' => true,
            ])->save();

            // P-29: a reset password also resets the trust of every device.
            $this->trustedDevices->revokeAll($user);
        });

        return $password;
    }
}
