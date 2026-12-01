<?php

use App\Models\LoginLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retention of login_logs (12 months, docs/modelo-datos.md).
Schedule::command('model:prune', ['--model' => [LoginLog::class]])->monthly();
