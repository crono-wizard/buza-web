<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * AUT-08: replaces the password with a random temporary one that must be changed
 * at the next login. The plain password is returned once to be handed over.
 */
class SetTemporaryPassword
{
    public const LENGTH = 14;

    public function handle(User $user): string
    {
        // Letters and digits only: it is read aloud or typed on a tablet.
        $password = Str::password(self::LENGTH, symbols: false);

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
        ])->save();

        return $password;
    }
}
