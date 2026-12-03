<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Auth\Events\Login;

/**
 * A successful login clears the username+IP counter (AUT-02), also when the
 * login completes through the two-factor challenge, where Fortify does not.
 */
class ClearLoginThrottle
{
    public function __construct(private LoginRateLimiter $limiter) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->limiter->clearUser($event->user->username, (string) request()->ip());
        }
    }
}
