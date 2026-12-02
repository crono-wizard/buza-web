<?php

namespace App\Providers;

use App\Enums\Role;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
        Event::subscribe(RecordAuthenticationEvents::class);

        // AUT-03: two-factor is mandatory for admins, optional for staff.
        Gate::define('disable-own-two-factor', fn (User $user) => ! $user->isAdmin());

        // P-14: password recovery by email only for active admins.
        Auth::provider('active_admins', fn ($app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn ($query) => $query->where('role', Role::Admin)->where('is_active', true)));
    }
}
