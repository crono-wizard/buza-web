<?php

namespace App\Services\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Login throttling and lockout (AUT-02).
 *
 * Only failed attempts are counted (Fortify calls increment() on failure).
 * Reaching 5 failures per minute for username+IP, or 20 per minute for an IP,
 * locks that key for 15 minutes. A successful login clears the username+IP
 * counter and lock, never the IP ones (several devices share a branch IP).
 *
 * Replaces Fortify's limiter in the container, so EnsureLoginIsNotThrottled,
 * AttemptToAuthenticate and PrepareAuthenticatedSession use it.
 */
class LoginRateLimiter extends FortifyLoginRateLimiter
{
    public const MAX_PER_USER_IP = 5;

    public const MAX_PER_IP = 20;

    public const DECAY_SECONDS = 60;

    public const LOCK_SECONDS = 900;

    public function attempts(Request $request)
    {
        return $this->limiter->attempts($this->userKey($this->username($request), $request->ip()));
    }

    public function tooManyAttempts(Request $request)
    {
        return $this->isLocked($this->userKey($this->username($request), $request->ip()))
            || $this->isLocked($this->ipKey($request->ip()));
    }

    public function increment(Request $request)
    {
        $this->hit($this->userKey($this->username($request), $request->ip()), self::MAX_PER_USER_IP);
        $this->hit($this->ipKey($request->ip()), self::MAX_PER_IP);
    }

    public function availableIn(Request $request)
    {
        return max(
            $this->limiter->availableIn($this->lockKey($this->userKey($this->username($request), $request->ip()))),
            $this->limiter->availableIn($this->lockKey($this->ipKey($request->ip()))),
        );
    }

    public function clear(Request $request)
    {
        $this->clearUser($this->username($request), $request->ip());
    }

    /**
     * Clear the counter and lock of a username+IP pair. Returns whether it was locked.
     */
    public function clearUser(string $username, string $ip): bool
    {
        return $this->clearKey($this->userKey($username, $ip));
    }

    /**
     * Clear the counter and lock of an IP. Returns whether it was locked.
     */
    public function clearIp(string $ip): bool
    {
        return $this->clearKey($this->ipKey($ip));
    }

    private function hit(string $key, int $max): void
    {
        if ($this->limiter->hit($key, self::DECAY_SECONDS) >= $max) {
            $this->limiter->hit($this->lockKey($key), self::LOCK_SECONDS);
        }
    }

    private function isLocked(string $key): bool
    {
        return $this->limiter->attempts($this->lockKey($key)) > 0;
    }

    private function clearKey(string $key): bool
    {
        $wasLocked = $this->isLocked($key);

        $this->limiter->clear($key);
        $this->limiter->clear($this->lockKey($key));

        return $wasLocked;
    }

    private function username(Request $request): string
    {
        $username = $request->input(Fortify::username());

        return is_string($username) ? $username : '';
    }

    private function userKey(string $username, string $ip): string
    {
        return 'login:user:'.Str::transliterate(Str::lower(trim($username))).'|'.$ip;
    }

    private function ipKey(string $ip): string
    {
        return 'login:ip:'.$ip;
    }

    private function lockKey(string $key): string
    {
        return $key.':lock';
    }
}
