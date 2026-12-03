<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateUser;
use App\Actions\Fortify\DisableRememberMe;
use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatableUnlessTrusted;
use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Controllers\Auth\TwoFactorAuthenticationController;
use App\Http\Responses\PasswordUpdateResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\PasswordUpdateResponse as PasswordUpdateResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticationController as FortifyTwoFactorAuthenticationController;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // AUT-02: failure-only counters per username+IP and per IP, 15 min lockout.
        $this->app->singleton(LoginRateLimiter::class);
        $this->app->alias(LoginRateLimiter::class, FortifyLoginRateLimiter::class);

        $this->app->singleton(PasswordUpdateResponseContract::class, PasswordUpdateResponse::class);

        // AUT-03: an admin cannot disable their own two-factor authentication.
        $this->app->bind(FortifyTwoFactorAuthenticationController::class, TwoFactorAuthenticationController::class);

        // P-29: a valid code can also trust the device for 30 days.
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     *
     * Registration, profile updates and password recovery by email are disabled
     * (P-14): users are created by an admin, and a forgotten password is reset by
     * an admin or with buza:reset-password.
     */
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        // P-29: the challenge is skipped from a trusted device of the same user.
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatableUnlessTrusted::class);
        Fortify::authenticateUsing(fn (Request $request) => app(AuthenticateUser::class)->handle($request));

        // Fortify's default login pipeline plus DisableRememberMe.
        Fortify::authenticateThrough(fn () => [
            DisableRememberMe::class,
            EnsureLoginIsNotThrottled::class,
            CanonicalizeUsername::class,
            RedirectsIfTwoFactorAuthenticatable::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        // 5 challenge attempts per minute per challenged user (shared by all their
        // sessions and IPs); the IP is a fallback when there is no pending login.
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)
                ->by('user:'.($request->session()->get('login.id') ?? 'none:'.$request->ip()))
                ->response(fn (Request $request) => redirect()->route('two-factor.login')->withErrors([
                    $request->filled('recovery_code') ? 'recovery_code' : 'code' => __('auth.throttle'),
                ]));
        });
    }
}
