<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public website routes (SITE_DOMAIN)
|--------------------------------------------------------------------------
|
| Must never link to the management domain.
|
*/

Route::view('/', 'site.home')->name('site.home');
