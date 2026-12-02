<?php

namespace App\Http\Controllers\Auth;

use App\Http\Responses\PasswordResetLinkRequestedResponse;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController as FortifyController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

/**
 * Fortify's reset link controller, bound in its place, with a limit per IP
 * (the broker already limits per account). Over the limit nothing is sent and
 * the answer is the usual generic one.
 */
class PasswordResetLinkController extends FortifyController
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 15 * 60;

    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        $key = 'password-reset-link:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return app(PasswordResetLinkRequestedResponse::class);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return parent::store($request);
    }
}
