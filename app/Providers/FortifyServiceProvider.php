<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateUser;
use App\Actions\Fortify\DisableRememberMe;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Controllers\Auth\TwoFactorAuthenticationController;
use App\Http\Responses\PasswordUpdateResponse;
use App\Services\Auth\LoginRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\PasswordUpdateResponse as PasswordUpdateResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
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
    }

    /**
     * Bootstrap any application services.
     *
     * Registration and profile updates are disabled (users are created by an admin).
     * Pending for the authentication module (docs/arquitectura.md §10):
     * admin-only password reset (P-14).
     */
    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);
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

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
