<?php

namespace App\Services\Auth;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as CookieObject;

/**
 * "Confiar en este dispositivo 30 días" for the two-factor challenge (AUT-03, P-29).
 *
 * The browser keeps a random token in an HttpOnly cookie, encrypted and
 * authenticated by EncryptCookies; the database keeps only its SHA-256. The
 * cookie is host-only, so it is only sent to the management domain that set it.
 * One cookie per browser: trusting it again (any user) replaces the previous token.
 */
class TrustedDevices
{
    private const TOKEN_LENGTH = 64;

    public function cookieName(): string
    {
        return config('buza.trusted_devices.cookie');
    }

    /**
     * Stores a new trusted device for the user and returns the cookie to attach.
     */
    public function trust(User $user, Request $request): CookieObject
    {
        $token = Str::random(self::TOKEN_LENGTH);
        $days = (int) config('buza.trusted_devices.days');

        // The browser can only hold one token: the replaced one is useless.
        $this->query($request)?->delete();

        $user->trustedDevices()->create([
            'token_hash' => $this->hash($token),
            'user_agent' => $request->userAgent() === null ? null : mb_substr($request->userAgent(), 0, 255),
            'ip' => (string) $request->ip(),
            'expires_at' => now()->addDays($days),
        ]);

        return Cookie::make(
            $this->cookieName(),
            $token,
            minutes: $days * 24 * 60,
            path: '/',
            domain: null,
            secure: config('session.secure') || app()->isProduction(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    /**
     * The user's valid (not expired, not revoked) device for this browser, if any.
     * A cookie of another user, an expired or a tampered one gives null.
     */
    public function findValid(Request $request, User $user): ?TrustedDevice
    {
        return $this->query($request)?->whereBelongsTo($user)->valid()->first();
    }

    /** This browser's device, whoever it belongs to (to mark it in the list). */
    public function current(Request $request): ?TrustedDevice
    {
        return $this->query($request)?->first();
    }

    public function markUsed(TrustedDevice $device): void
    {
        $device->forceFill(['last_used_at' => now()])->save();
    }

    /**
     * Password change or reset, two-factor reset or disable, user deactivation.
     */
    public function revokeAll(User $user): void
    {
        $user->trustedDevices()->delete();
    }

    public function forgetCookie(): CookieObject
    {
        return Cookie::forget($this->cookieName());
    }

    private function query(Request $request): ?Builder
    {
        $token = $request->cookie($this->cookieName());

        if (! is_string($token) || strlen($token) !== self::TOKEN_LENGTH) {
            return null;
        }

        return TrustedDevice::where('token_hash', $this->hash($token));
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
