<?php

namespace App\Actions\Fortify;

use App\Enums\LoginEvent;
use App\Services\Auth\LoginLogger;
use App\Services\Auth\TrustedDevices;
use Illuminate\Contracts\Auth\StatefulGuard;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify's login step that sends users with two-factor to the challenge,
 * except from a trusted device of that same user (AUT-03, P-29).
 *
 * The password is always validated first; the login lock (AUT-02) already ran
 * earlier in the pipeline. The device is only marked as used, and logged as
 * trusted_device_used, once the rest of the pipeline logged the user in.
 */
class RedirectIfTwoFactorAuthenticatableUnlessTrusted extends RedirectIfTwoFactorAuthenticatable
{
    public function __construct(
        StatefulGuard $guard,
        LoginRateLimiter $limiter,
        private TrustedDevices $trustedDevices,
        private LoginLogger $logger,
    ) {
        parent::__construct($guard, $limiter);
    }

    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        // Fortify runs with 'confirm' => true: only a confirmed two-factor is challenged.
        if (! $user->hasConfirmedTwoFactor()) {
            return $next($request);
        }

        $device = $this->trustedDevices->findValid($request, $user);

        if ($device === null) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        $response = $next($request);

        $this->trustedDevices->markUsed($device);
        $this->logger->record(LoginEvent::TrustedDeviceUsed, $user, null, $request->ip(), $request->userAgent());

        return $response;
    }
}
