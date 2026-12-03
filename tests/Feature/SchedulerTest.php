<?php

use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Hostinger disables proc_open/exec: every scheduled task must run in-process.
 */

function scheduledEvents(): array
{
    return app(Schedule::class)->events();
}

it('registers only in-process tasks', function () {
    expect(scheduledEvents())->not->toBeEmpty();

    foreach (scheduledEvents() as $event) {
        expect($event)->toBeInstanceOf(CallbackEvent::class, "Task [{$event->getSummaryForDisplay()}] runs as a subprocess");
    }
});

it('prunes old login logs from the monthly scheduled task', function () {
    $user = User::factory()->create();
    $old = LoginLog::create(['user_id' => $user->id, 'username' => 'x', 'event' => 'failed', 'ip' => '127.0.0.1']);
    $old->forceFill(['created_at' => now()->subMonths(13)])->save();
    LoginLog::create(['user_id' => $user->id, 'username' => 'x', 'event' => 'failed', 'ip' => '127.0.0.1']);

    $event = collect(scheduledEvents())->first(fn ($event) => $event->description === 'prune-login-logs');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 1 * *');

    $event->run(app());

    expect(LoginLog::count())->toBe(1);
});
