<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

beforeEach(function () {
    RateLimiter::clear('login');
    $this->user = User::factory()->create([
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ]);
});

function attemptLogin(string $username, string $password)
{
    return test()->withServerVariables([
        'REMOTE_ADDR' => '203.0.113.7',
        'HTTP_USER_AGENT' => 'Tableta POS',
    ])->post(gestion('/login'), ['username' => $username, 'password' => $password]);
}

it('logs a successful login and updates last_login_at without touching updated_at', function () {
    $this->travelTo(now()->startOfMinute());
    $updatedAt = $this->user->updated_at;
    $this->travel(5)->minutes();

    attemptLogin('cajero', 'contrasena-segura');

    $log = LoginLog::sole();
    expect($log->event)->toBe(LoginEvent::Success)
        ->and($log->user_id)->toBe($this->user->id)
        ->and($log->username)->toBe('cajero')
        ->and($log->ip)->toBe('203.0.113.7')
        ->and($log->user_agent)->toBe('Tableta POS')
        ->and($log->created_at->equalTo(now()))->toBeTrue();

    $fresh = $this->user->fresh();
    expect($fresh->last_login_at->equalTo(now()))->toBeTrue()
        ->and($fresh->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('logs a failed login of an existing user without storing the password', function () {
    attemptLogin('cajero', 'incorrecta');

    $log = LoginLog::sole();
    expect($log->event)->toBe(LoginEvent::Failed)
        ->and($log->user_id)->toBe($this->user->id)
        ->and($log->username)->toBe('cajero')
        ->and(json_encode($log->getAttributes()))->not->toContain('incorrecta');

    expect($this->user->fresh()->last_login_at)->toBeNull();
});

it('logs a failed login of an unknown username with the typed username', function () {
    attemptLogin('Fantasma', 'incorrecta');

    $log = LoginLog::sole();
    expect($log->event)->toBe(LoginEvent::Failed)
        ->and($log->user_id)->toBeNull()
        ->and($log->username)->toBe('fantasma');
});

it('truncates a long username and user agent', function () {
    $this->withServerVariables(['HTTP_USER_AGENT' => str_repeat('a', 400)])
        ->post(gestion('/login'), ['username' => str_repeat('x', 80), 'password' => 'incorrecta']);

    $log = LoginLog::sole();
    expect(mb_strlen($log->username))->toBe(50)
        ->and(mb_strlen($log->user_agent))->toBe(255);
});

it('logs a logout', function () {
    $this->actingAs($this->user)->post(gestion('/logout'));

    $log = LoginLog::sole();
    expect($log->event)->toBe(LoginEvent::Logout)
        ->and($log->user_id)->toBe($this->user->id)
        ->and($log->username)->toBe('cajero');
});

it('logs a lockout with the typed username', function () {
    $request = Request::create(gestion('/login'), 'POST', ['username' => ' CAJERO ']);

    event(new Lockout($request));

    $log = LoginLog::sole();
    expect($log->event)->toBe(LoginEvent::Locked)
        ->and($log->user_id)->toBe($this->user->id)
        ->and($log->username)->toBe('cajero');
});

it('logs a lockout of an unknown username', function () {
    event(new Lockout(Request::create(gestion('/login'), 'POST', ['username' => 'nadie'])));

    expect(LoginLog::sole())
        ->event->toBe(LoginEvent::Locked)
        ->user_id->toBeNull()
        ->username->toBe('nadie');
});

it('logs a failed two-factor challenge', function () {
    event(new TwoFactorAuthenticationFailed($this->user));

    expect(LoginLog::sole())
        ->event->toBe(LoginEvent::TwoFactorFailed)
        ->user_id->toBe($this->user->id);
});

it('logs a password reset', function () {
    event(new PasswordReset($this->user));

    expect(LoginLog::sole())
        ->event->toBe(LoginEvent::PasswordReset)
        ->user_id->toBe($this->user->id);
});

it('keeps the log when the user is deleted', function () {
    attemptLogin('cajero', 'incorrecta');

    $this->user->delete();

    expect(LoginLog::sole())
        ->user_id->toBeNull()
        ->username->toBe('cajero');
});

it('rejects an unknown event at the database level', function () {
    DB::table('login_logs')->insert([
        'username' => 'cajero',
        'event' => 'hacked',
        'ip' => '127.0.0.1',
        'created_at' => now(),
    ]);
})->throws(QueryException::class);

it('prunes logs older than twelve months', function () {
    $this->travelTo(now()->subMonths(13));
    attemptLogin('cajero', 'incorrecta');
    $this->travelBack();
    attemptLogin('cajero', 'incorrecta');

    $this->artisan('model:prune', ['--model' => [LoginLog::class]])->assertSuccessful();

    expect(LoginLog::count())->toBe(1)
        ->and(LoginLog::sole()->created_at->greaterThan(now()->subMonths(12)))->toBeTrue();
});
