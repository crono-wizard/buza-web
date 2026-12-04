<?php

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Services\Audit\ActivityLogger;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;

/*
 * BIT-04, P-16: the activity log keeps 12 months; purged monthly, in-process.
 */

beforeEach(function () {
    $this->travelTo(now()->subMonths(13));
    app(ActivityLogger::class)->log(ActivityAction::UserCreated);
    $this->travelBack();

    $this->travelTo(now()->subMonths(11));
    app(ActivityLogger::class)->log(ActivityAction::UserUpdated);
    $this->travelBack();

    app(ActivityLogger::class)->log(ActivityAction::UserDeactivated);
});

it('prunes logs older than twelve months and keeps the rest', function () {
    $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();

    expect(ActivityLog::pluck('action')->sort()->values()->all())->toBe(['user.deactivated', 'user.updated']);
});

it('runs from the monthly in-process scheduled task', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'prune-activity-logs');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->expression)->toBe('0 0 1 * *');

    $event->run(app());

    expect(ActivityLog::count())->toBe(2);
});
