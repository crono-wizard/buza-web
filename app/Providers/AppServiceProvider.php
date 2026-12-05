<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationEvents;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CashSessionScope;
use App\Services\CashSessions\PerBranchDailyScope;
use App\Services\Settings\Settings;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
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

        // CAJ-07: the cash session rule lives here (arquitectura §7.3).
        $this->app->bind(CashSessionScope::class, PerBranchDailyScope::class);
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

        // Short, stable names in activity_logs.subject_type (not class names).
        Relation::morphMap([
            'user' => User::class,
            'branch' => Branch::class,
            'product_category' => ProductCategory::class,
            'product' => Product::class,
            'size' => Size::class,
            'topping' => Topping::class,
            'topping_category' => ToppingCategory::class,
            'sale' => Sale::class,
            'cash_session' => CashSession::class,
            'cash_movement' => CashMovement::class,
        ]);

        // Visible URLs in Spanish: /admin/usuarios/crear, /admin/usuarios/{user}/editar.
        Route::resourceVerbs(['create' => 'crear', 'edit' => 'editar']);
        Route::patterns(['sale' => '[0-9]+', 'cashSession' => '[0-9]+', 'anySale' => '[0-9]+', 'anyCashSession' => '[0-9]+']);

        // @money($sale->total): "$1,085.00" (escaped).
        Blade::directive('money', fn (string $expression) => "<?php echo e(\\App\\Services\\Pricing\\Money::display({$expression})); ?>");

        // AUT-03, P-44: an admin can turn off their own two-factor only when the
        // security setting does not require it; staff always can.
        Gate::define('disable-own-two-factor', fn (User $user) => ! $user->isAdmin() || ! app(Settings::class)->requireAdminTwoFactor());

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
