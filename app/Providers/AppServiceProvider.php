<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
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
    }
}
