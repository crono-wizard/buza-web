<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\Site\RedirectWwwController;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\EnsureActiveBranch;
use App\Http\Middleware\EnsureMode;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\RequireTwoFactorForAdmins;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        using: function () {
            // Health check: management domain only, without session/CSRF middleware.
            Route::domain(config('buza.domains.gestion'))
                ->get('/up', HealthController::class)
                ->name('health');

            Route::middleware('web')
                ->domain(config('buza.domains.gestion'))
                ->group(base_path('routes/gestion.php'));

            // www.<site> -> <site> (301), any path and method, no middleware.
            Route::domain('www.'.config('buza.domains.site'))
                ->any('/{path?}', RedirectWwwController::class)
                ->where('path', '.*')
                ->name('site.www-redirect');

            Route::middleware('web')
                ->domain(config('buza.domains.site'))
                ->group(base_path('routes/site.php'));
        },
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        PreventRequestsDuringMaintenance::except('/up');

        // Trusted proxies: none (Laravel's default). Trusting '*' would let any
        // client fake X-Forwarded-For and dodge the per-IP login lock (AUT-02).
        // If staging shows a proxy/CDN in front, trust only its ranges here:
        // $middleware->trustProxies(at: [...]). See docs/arquitectura.md §10.3.

        // Global: every response of both domains, including /up, errors and 404s.
        $middleware->append([SecurityHeaders::class, NoIndex::class]);

        // Authenticated session rules of the management app, in this order:
        // active user (AUT-09), idle timeout (AUT-06), required password change (AUT-08),
        // mandatory admin two-factor (AUT-03) and active branch / mode (AUT-04, AUT-05).
        // Applied to the app routes and to Fortify's routes (config/fortify.php).
        $middleware->group('gestion.session', [
            EnsureUserIsActive::class,
            EnforceIdleTimeout::class,
            EnsurePasswordChanged::class,
            RequireTwoFactorForAdmins::class,
            ResolveBranchContext::class,
        ]);

        // These run before route model binding: {sale} and {cashSession} are read
        // through BranchScope, which needs the active branch (fails closed without it).
        foreach ([EnsureUserIsActive::class, EnforceIdleTimeout::class, EnsurePasswordChanged::class,
            RequireTwoFactorForAdmins::class, ResolveBranchContext::class] as $sessionMiddleware) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $sessionMiddleware);
        }

        $middleware->alias([
            'branch.active' => EnsureActiveBranch::class,
            'mode' => EnsureMode::class,
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
