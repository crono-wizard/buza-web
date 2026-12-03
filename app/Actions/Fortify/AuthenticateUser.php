<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Fortify authentication callback (AUT-01, AUT-09).
 *
 * Inactive users get the same generic failure as a wrong password.
 * The username has already been lowercased by CanonicalizeUsername.
 */
class AuthenticateUser
{
    public function handle(Request $request): ?User
    {
        $user = User::active()->where('username', (string) $request->input('username'))->first();

        if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
            return null;
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $request->input('password')])->save();
        }

        return $user;
    }
}
