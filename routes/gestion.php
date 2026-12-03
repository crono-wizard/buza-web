<?php

use App\Http\Controllers\Auth\TrustedDeviceController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\Gestion\Admin\ApplyBasePriceController;
use App\Http\Controllers\Gestion\Admin\BranchController;
use App\Http\Controllers\Gestion\Admin\BranchPriceController;
use App\Http\Controllers\Gestion\Admin\PriceController;
use App\Http\Controllers\Gestion\Admin\ProductController;
use App\Http\Controllers\Gestion\Admin\SizeController;
use App\Http\Controllers\Gestion\Admin\ToppingController;
use App\Http\Controllers\Gestion\Admin\UserController;
use App\Http\Controllers\Gestion\Admin\UserPasswordResetController;
use App\Http\Controllers\Gestion\Admin\UserStatusController;
use App\Http\Controllers\Gestion\Admin\UserTwoFactorResetController;
use App\Http\Controllers\Gestion\Auth\BranchSelectionController;
use App\Http\Controllers\Gestion\Auth\ModeController;
use App\Http\Controllers\RobotsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Management app routes (GESTION_DOMAIN)
|--------------------------------------------------------------------------
|
| Authentication routes (login, logout, 2FA, password change) are registered
| by Fortify on this same domain (config/fortify.php).
|
*/

Route::get('/robots.txt', [RobotsController::class, 'gestion'])->name('gestion.robots');

Route::middleware(['auth', 'gestion.session'])->group(function () {
    // Provisional home by mode; replaced by the POS (Venta) and the dashboard (Administración).
    Route::view('/', 'gestion.home')->name('gestion.home');

    // Active branch (AUT-04) and modes (AUT-05). An admin enters Venta by choosing a branch.
    Route::get('/sucursal', [BranchSelectionController::class, 'show'])->name('branch.select');
    Route::post('/sucursal', [BranchSelectionController::class, 'store'])->name('branch.select.store');
    Route::post('/modo/administracion', ModeController::class)->middleware('role:admin')->name('mode.admin');

    // Own password change (AUT-07) and required change of a temporary one (AUT-08).
    // The form submits to Fortify's PUT /user/password (user-password.update).
    Route::view('/contrasena', 'auth.change-password')->name('password.change');

    Route::get('/seguridad/2fa', TwoFactorSetupController::class)
        ->middleware('password.confirm')
        ->name('two-factor.setup');

    // Trusted devices for the two-factor challenge (P-29), listed on /seguridad/2fa.
    Route::middleware('password.confirm')->group(function () {
        Route::delete('/seguridad/dispositivos', [TrustedDeviceController::class, 'destroyAll'])
            ->name('trusted-devices.destroy-all');
        Route::delete('/seguridad/dispositivos/{trustedDevice}', [TrustedDeviceController::class, 'destroy'])
            ->middleware('can:delete,trustedDevice')
            ->name('trusted-devices.destroy');
    });
});

/*
| Administración: admins in Administración mode only (docs/arquitectura.md §4.2).
*/
Route::middleware(['auth', 'gestion.session', 'role:admin', 'mode:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // SUC-01, SUC-02: no destroy, branches are deactivated.
        Route::resource('sucursales', BranchController::class)
            ->except(['show', 'destroy'])
            ->parameters(['sucursales' => 'branch'])
            ->names('branches');

        // USR-01..USR-04, USR-06: no destroy, users are deactivated.
        Route::resource('usuarios', UserController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'user'])
            ->names('users');
        Route::patch('usuarios/{user}/estado', UserStatusController::class)->name('users.status');
        Route::post('usuarios/{user}/restablecer-contrasena', UserPasswordResetController::class)->name('users.reset-password');
        Route::post('usuarios/{user}/quitar-2fa', UserTwoFactorResetController::class)->name('users.reset-two-factor');

        // Catálogo (CAT-01..05): no destroy, items are deactivated.
        Route::resource('productos', ProductController::class)
            ->except(['show', 'destroy'])->parameters(['productos' => 'product'])->names('products');
        Route::resource('tamanos', SizeController::class)
            ->except(['show', 'destroy'])->parameters(['tamanos' => 'size'])->names('sizes');
        Route::resource('toppings', ToppingController::class)
            ->except(['show', 'destroy'])->names('toppings');

        // Precios (PRE-01..05).
        Route::get('precios', [PriceController::class, 'edit'])->name('prices.edit');
        Route::put('precios', [PriceController::class, 'update'])->name('prices.update');
        Route::post('precios/aplicar-base', ApplyBasePriceController::class)->name('prices.apply-base');
        Route::get('precios/sucursales/{branch}', [BranchPriceController::class, 'edit'])->name('branch-prices.edit');
        Route::put('precios/sucursales/{branch}', [BranchPriceController::class, 'update'])->name('branch-prices.update');
    });
