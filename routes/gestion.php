<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Management app routes (GESTION_DOMAIN)
|--------------------------------------------------------------------------
*/

Route::view('/', 'gestion.home')->name('gestion.home');
