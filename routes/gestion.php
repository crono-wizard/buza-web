<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Management app routes (GESTION_DOMAIN)
|--------------------------------------------------------------------------
|
| Authentication routes (login, logout, 2FA, password reset) are registered
| by Fortify on this same domain (config/fortify.php).
|
*/

Route::middleware('auth')->group(function () {
    // Provisional home (auth module); replaced by the POS / admin dashboard.
    Route::view('/', 'gestion.home')->name('gestion.home');
});
