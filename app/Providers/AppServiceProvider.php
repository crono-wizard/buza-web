<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Active branch and mode of the request (docs/arquitectura.md §5).
        $this->app->scoped(BranchContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // HTTPS in production: generated URLs always use https (docs/arquitectura.md §10.3).
        // The http -> https redirect lives in public/.htaccess.
        URL::forceHttps($this->app->isProduction());

        Event::subscribe(RecordAuthenticationEvents::class);

        // Visible URLs in Spanish: /admin/usuarios/crear, /admin/usuarios/{user}/editar.
        Route::resourceVerbs(['create' => 'crear', 'edit' => 'editar']);

        // AUT-03: two-factor is mandatory for admins, optional for staff.
        Gate::define('disable-own-two-factor', fn (User $user) => ! $user->isAdmin());

        // Error pages: management layout only on the management domain; any other
        // host (site, www, bare IP) gets the site layout, which never links to it.
        View::composer('errors.layout', function ($view) {
            $isManagement = request()->getHost() === config('buza.domains.gestion');

            $view->with([
                'isManagement' => $isManagement,
                'errorLayout' => $isManagement ? 'layouts.gestion' : 'layouts.site',
            ]);
        });
    }
}
