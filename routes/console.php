<?php

use App\Models\LoginLog;
use App\Models\TrustedDevice;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled tasks
|--------------------------------------------------------------------------
|
| Hostinger disables proc_open/exec, and Schedule::command() runs as a
| subprocess. Every task must run in-process: Schedule::call() + Artisan::call().
| Never Schedule::command(), Schedule::exec() or shell calls.
|
*/

// Retention of login_logs (12 months, docs/modelo-datos.md, P-16).
Schedule::call(fn () => Artisan::call('model:prune', ['--model' => [LoginLog::class]]))
    ->name('prune-login-logs')
    ->monthly();

// Expired trusted devices (P-29): ignored once expired, deleted daily.
Schedule::call(fn () => Artisan::call('model:prune', ['--model' => [TrustedDevice::class]]))
    ->name('prune-trusted-devices')
    ->daily();
