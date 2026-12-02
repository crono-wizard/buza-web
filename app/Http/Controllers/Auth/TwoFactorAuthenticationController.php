<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController as FortifyController;

/**
 * Fortify's enable/disable controller, bound in its place, with the rule that an
 * admin cannot disable their own two-factor authentication (AUT-03).
 *
 * The rule lives here and not in DisableTwoFactorAuthentication because an admin
 * resetting another user's two-factor (USR-04) reuses that action.
 */
class TwoFactorAuthenticationController extends FortifyController
{
    public function destroy(Request $request, DisableTwoFactorAuthentication $disable)
    {
        Gate::authorize('disable-own-two-factor');

        return parent::destroy($request, $disable);
    }
}
