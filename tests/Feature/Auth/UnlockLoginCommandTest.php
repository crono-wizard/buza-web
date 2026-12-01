<?php

use App\Models\User;
use App\Services\Auth\LoginRateLimiter;

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);
    User::factory()->create(['username' => 'cajero', 'password' => 'contrasena-segura']);
});

function failLogin(string $ip, string $username, int $times): void
{
    foreach (range(1, $times) as $attempt) {
        test()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(gestion('/login'), ['username' => $username, 'password' => 'incorrecta']);
    }
}

function canLogin(string $ip, string $username = 'cajero'): bool
{
    $response = test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(gestion('/login'), ['username' => $username, 'password' => 'contrasena-segura']);
    $ok = auth()->check();
    if ($ok) {
        auth()->logout();
    }

    return $ok && $response->isRedirect();
}

it('unlocks an IP and the username locks on that IP', function () {
    failLogin('198.51.100.10', 'cajero', 5);
    foreach (['uno', 'dos', 'tres'] as $username) {
        failLogin('198.51.100.10', $username, 4);
    }
    failLogin('198.51.100.10', 'cuatro', 3);
    expect(canLogin('198.51.100.10'))->toBeFalse();

    $this->artisan('buza:unlock', ['target' => '198.51.100.10'])
        ->expectsOutputToContain('Bloqueos eliminados')
        ->expectsOutputToContain('IP 198.51.100.10')
        ->expectsOutputToContain('usuario cajero desde 198.51.100.10')
        ->assertSuccessful();

    expect(canLogin('198.51.100.10'))->toBeTrue();
});

it('unlocks a username on every IP without touching IP locks', function () {
    failLogin('198.51.100.10', 'cajero', 5);
    failLogin('198.51.100.20', 'cajero', 5);
    foreach (['uno', 'dos', 'tres', 'cuatro', 'cinco'] as $username) {
        failLogin('198.51.100.30', $username, 4);
    }

    $this->artisan('buza:unlock', ['target' => 'CAJERO'])
        ->expectsOutputToContain('usuario cajero desde 198.51.100.10')
        ->expectsOutputToContain('usuario cajero desde 198.51.100.20')
        ->assertSuccessful();

    expect(canLogin('198.51.100.10'))->toBeTrue()
        ->and(canLogin('198.51.100.20'))->toBeTrue()
        ->and(canLogin('198.51.100.30'))->toBeFalse();
});

it('reports when there is nothing to unlock', function () {
    failLogin('198.51.100.10', 'cajero', 2);

    $this->artisan('buza:unlock', ['target' => 'cajero'])
        ->expectsOutput('No había bloqueos activos para cajero.')
        ->assertSuccessful();

    $this->artisan('buza:unlock', ['target' => '198.51.100.10'])
        ->expectsOutput('No había bloqueos activos para 198.51.100.10.')
        ->assertSuccessful();
});

it('also clears the failure counter when unlocking', function () {
    failLogin('198.51.100.10', 'cajero', 5);

    $this->artisan('buza:unlock', ['target' => 'cajero'])->assertSuccessful();

    expect(app(LoginRateLimiter::class)->clearUser('cajero', '198.51.100.10'))->toBeFalse();
    failLogin('198.51.100.10', 'cajero', 4);
    expect(canLogin('198.51.100.10'))->toBeTrue();
});
