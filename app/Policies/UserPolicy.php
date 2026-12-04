<?php

namespace App\Policies;

use App\Models\User;

/**
 * User administration (USR-01..USR-04). The route group already requires an
 * admin; these rules add what an admin cannot do to their own account (their
 * own password and two-factor are managed on /contrasena and /seguridad/2fa).
 */
class UserPolicy
{
    public function toggleActive(User $admin, User $user): bool
    {
        return $admin->isAdmin() && $admin->isNot($user);
    }

    public function resetPassword(User $admin, User $user): bool
    {
        return $admin->isAdmin() && $admin->isNot($user);
    }

    public function resetTwoFactor(User $admin, User $user): bool
    {
        return $admin->isAdmin() && $admin->isNot($user) && $user->two_factor_secret !== null;
    }
}
