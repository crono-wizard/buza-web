<?php

use App\Http\Controllers\Auth\TrustedDeviceController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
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
    // Provisional home (auth module); replaced by the POS / admin dashboard.
    Route::view('/', 'gestion.home')->name('gestion.home');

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
