<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * USR-03: deactivates (closing sessions, AUT-09) or reactivates a user. Never
 * oneself (UserPolicy) and never the last active admin (DeactivateUser).
 */
class UserStatusController extends Controller
{
    public function __invoke(User $user, DeactivateUser $deactivateUser, ReactivateUser $reactivateUser): RedirectResponse
    {
        Gate::authorize('toggleActive', $user);

        if ($user->is_active) {
            $deactivateUser->handle($user);
            $status = "Se desactivó a {$user->username} y se cerraron sus sesiones.";
        } else {
            $reactivateUser->handle($user);
            $status = "Se reactivó a {$user->username}.";
        }

        return redirect()->route('admin.users.edit', $user)->with('status', $status);
    }
}
