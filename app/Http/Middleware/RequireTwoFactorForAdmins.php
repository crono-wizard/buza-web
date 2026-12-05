<?php

namespace App\Http\Middleware;

use App\Services\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AUT-03, P-44: when the security setting requires two-factor from admins, an
 * admin without it confirmed can only set it up, change a temporary password or
 * log out. With the setting off (the default) it does nothing.
 */
class RequireTwoFactorForAdmins
{
    /** Routes reachable while the admin's two-factor setup is pending. */
    private const ALLOWED_ROUTES = [
        'two-factor.setup',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        // Fortify's two-factor routes require a recent password confirmation.
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'password.change',
        'user-password.update',
        'logout',
    ];

    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && $user->isAdmin()
            && ! $user->hasConfirmedTwoFactor()
            && ! $request->routeIs(...self::ALLOWED_ROUTES)
            && $this->settings->requireAdminTwoFactor()) {
            return redirect()->route('two-factor.setup');
        }

        return $next($request);
    }
}
