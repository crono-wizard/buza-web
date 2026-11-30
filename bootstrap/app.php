<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\Site\RedirectWwwController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
