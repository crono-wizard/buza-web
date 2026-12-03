<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

/*
 * AUT-02: failed attempts only; 5/min per username+IP, 20/min per IP,
 * 15 min lockout with a generic message. Success clears username+IP only.
 */

const BRANCH_IP = '198.51.100.10';
const OTHER_IP = '198.51.100.99';

beforeEach(function () {
    // Fortify pads failed attempts to 200 ms; irrelevant for these tests.
    config(['auth.timebox_duration' => 0]);
    User::factory()->create(['username' => 'cajero', 'password' => 'contrasena-segura']);
    User::factory()->create(['username' => 'cajera', 'password' => 'contrasena-segura']);
});

function loginFrom(string $ip, string $username, string $password = 'contrasena-segura')
{
    $response = test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(gestion('/login'), ['username' => $username, 'password' => $password]);

    if (auth()->check()) {
        auth()->logout();
    }

    return $response;
}

function failFrom(string $ip, string $username, int $times): void
{
    foreach (range(1, $times) as $attempt) {
        loginFrom($ip, $username, 'incorrecta');
    }
}

function assertLocked($response): void
{
    $response->assertSessionHasErrors([
        'username' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.',
    ]);
    test()->assertGuest();
}

it('locks username+IP after five failures, even with the right password', function () {
    failFrom(BRANCH_IP, 'cajero', 5);

    assertLocked(loginFrom(BRANCH_IP, 'cajero'));
    $this->assertGuest();
});

it('allows the fifth attempt after four failures', function () {
    failFrom(BRANCH_IP, 'cajero', 4);

    loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
});

it('logs blocked attempts as locked', function () {
    failFrom(BRANCH_IP, 'cajero', 5);
    loginFrom(BRANCH_IP, 'cajero');

    $locked = LoginLog::where('event', LoginEvent::Locked)->sole();
    expect($locked->username)->toBe('cajero')
        ->and($locked->ip)->toBe(BRANCH_IP);
});

it('does not reveal the remaining lock time', function () {
    failFrom(BRANCH_IP, 'cajero', 5);

    $message = loginFrom(BRANCH_IP, 'cajero')->getSession()->get('errors')->first('username');

    expect($message)->not->toMatch('/\d/');
});

it('keeps the lock for fifteen minutes', function () {
    failFrom(BRANCH_IP, 'cajero', 5);

    $this->travel(14)->minutes();
    assertLocked(loginFrom(BRANCH_IP, 'cajero'));

    $this->travel(61)->seconds();
    loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
});

it('forgets failures older than one minute', function () {
    failFrom(BRANCH_IP, 'cajero', 4);
    $this->travel(61)->seconds();
    failFrom(BRANCH_IP, 'cajero', 4);

    loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
});

it('does not count successful logins', function () {
    foreach (range(1, 8) as $attempt) {
        loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
    }
});

it('clears the username+IP counter on success', function () {
    failFrom(BRANCH_IP, 'cajero', 4);
    loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
    failFrom(BRANCH_IP, 'cajero', 4);

    loginFrom(BRANCH_IP, 'cajero')->assertRedirect('/');
});

it('locks only that username on that IP', function () {
    failFrom(BRANCH_IP, 'cajero', 5);

    loginFrom(BRANCH_IP, 'cajera')->assertRedirect('/');
    loginFrom(OTHER_IP, 'cajero')->assertRedirect('/');
});

it('locks the IP after twenty failures across usernames', function () {
    foreach (['uno', 'dos', 'tres', 'cuatro', 'cinco'] as $username) {
        failFrom(BRANCH_IP, $username, 4);
    }

    assertLocked(loginFrom(BRANCH_IP, 'cajera'));
    loginFrom(OTHER_IP, 'cajera')->assertRedirect('/');
});

it('does not clear the IP counter on success', function () {
    foreach (['uno', 'dos', 'tres', 'cuatro'] as $username) {
        failFrom(BRANCH_IP, $username, 4);
    }
    failFrom(BRANCH_IP, 'cinco', 3);
    loginFrom(BRANCH_IP, 'cajera')->assertRedirect('/');

    failFrom(BRANCH_IP, 'seis', 1);

    assertLocked(loginFrom(BRANCH_IP, 'cajera'));
});

it('clears the username+IP counter when login completes through two-factor', function () {
    $secret = 'JBSWY3DPEHPK3PXP';
    User::factory()->withTwoFactor($secret)->create(['username' => 'segura', 'password' => 'contrasena-segura']);

    failFrom(BRANCH_IP, 'segura', 4);
    loginFrom(BRANCH_IP, 'segura')->assertRedirect(gestion('/two-factor-challenge'));

    $this->withServerVariables(['REMOTE_ADDR' => BRANCH_IP])
        ->post(gestion('/two-factor-challenge'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertRedirect('/');
    auth()->logout();

    failFrom(BRANCH_IP, 'segura', 4);
    loginFrom(BRANCH_IP, 'segura')->assertRedirect(gestion('/two-factor-challenge'));
});
