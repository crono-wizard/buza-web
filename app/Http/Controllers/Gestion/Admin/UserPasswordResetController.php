<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Users\ResetPassword;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * USR-04 / AUT-08: an admin resets another user's password. The temporary
 * password is shown once; sessions and trusted devices are closed.
 */
class UserPasswordResetController extends Controller
{
    public function __invoke(Request $request, User $user, ResetPassword $resetPassword): RedirectResponse
    {
        Gate::authorize('resetPassword', $user);

        $password = $resetPassword->handle($user, 'admin: '.$request->user()->username, $request->ip());

        return redirect()->route('admin.users.edit', $user)
            ->with('status', "Se restableció la contraseña de {$user->username}.")
            ->with('temporary_password', $password);
    }
}
