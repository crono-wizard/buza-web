<?php

namespace App\Providers;

use App\Enums\Role;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
        //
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

        // AUT-03: two-factor is mandatory for admins, optional for staff.
        Gate::define('disable-own-two-factor', fn (User $user) => ! $user->isAdmin());

        // P-14: password recovery by email only for active admins.
        Auth::provider('active_admins', fn ($app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('role', Role::Admin)->where('is_active', true)));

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
