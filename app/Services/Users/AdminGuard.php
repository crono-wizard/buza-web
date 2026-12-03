<?php

namespace App\Services\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * USR-03: the system never runs out of active admins. Call inside the
 * transaction that deactivates or demotes $user: the other active admins are
 * locked, so two admins cannot remove each other at the same time.
 */
class AdminGuard
{
    /**
     * @throws ValidationException
     */
    public function ensureAnotherActiveAdmin(User $user): void
    {
        if (! $user->isAdmin() || ! $user->is_active) {
            return;
        }

        $others = User::where('role', Role::Admin)
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                'user' => 'Debe quedar al menos un administrador activo.',
            ]);
        }
    }
}
