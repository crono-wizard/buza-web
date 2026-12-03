<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Users\ResetTwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * USR-04: an admin removes another user's two-factor (lost phone). An admin
 * must set it up again at the next login (RequireTwoFactorForAdmins).
 */
class UserTwoFactorResetController extends Controller
{
    public function __invoke(Request $request, User $user, ResetTwoFactor $resetTwoFactor): RedirectResponse
    {
        Gate::authorize('resetTwoFactor', $user);

        $resetTwoFactor->handle($user, 'admin: '.$request->user()->username, $request->ip());

        return redirect()->route('admin.users.edit', $user)
            ->with('status', "Se quitó la verificación en dos pasos de {$user->username} y se cerraron sus sesiones.");
    }
}
