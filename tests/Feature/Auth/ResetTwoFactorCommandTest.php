<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * AUT-03: last-resort two-factor reset from the server console (buza:reset-2fa).
 */

const RESET_QUESTION = '¿Quitar la verificación en dos pasos y cerrar sus sesiones?';
const RESET_WITH_PASSWORD_QUESTION = '¿Quitar la verificación en dos pasos, asignar una contraseña temporal y cerrar sus sesiones?';

beforeEach(function () {
    $this->admin = User::factory()->admin()->withTwoFactor()->create([
        'username' => 'duena',
        'password' => 'contrasena-segura',
    ]);
});

it('removes two-factor, closes sessions and logs two_factor_reset', function () {
    requireAdminTwoFactor();
    sessionRowFor($this->admin);
    $rememberToken = $this->admin->remember_token;

    $this->artisan('buza:reset-2fa', ['username' => 'DUENA'])
        ->expectsConfirmation(RESET_QUESTION, 'yes')
        ->expectsOutputToContain('Se quitó la verificación en dos pasos de duena')
        ->expectsOutputToContain('deberá configurar la verificación en dos pasos')
        ->assertSuccessful();

    $admin = $this->admin->fresh();
    expect($admin->two_factor_secret)->toBeNull()
        ->and($admin->two_factor_recovery_codes)->toBeNull()
        ->and($admin->two_factor_confirmed_at)->toBeNull()
        ->and($admin->remember_token)->not->toBe($rememberToken)
        ->and($admin->must_change_password)->toBeFalse()
        ->and(Hash::check('contrasena-segura', $admin->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $admin->id)->count())->toBe(0);

    expect(LoginLog::sole())
        ->event->toBe(LoginEvent::TwoFactorReset)
        ->user_id->toBe($admin->id)
        ->username->toBe('duena')
        ->user_agent->toBe('consola: buza:reset-2fa');
});

it('sends the admin back to the two-factor setup at the next login when the setting requires it', function () {
    requireAdminTwoFactor();

    $this->artisan('buza:reset-2fa', ['username' => 'duena'])
        ->expectsConfirmation(RESET_QUESTION, 'yes')
        ->assertSuccessful();

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura'])
        ->assertRedirect('/');
    $this->get(gestion('/'))->assertRedirect(gestion('/seguridad/2fa'));
});

// P-44: with the setting off (default) the admin goes straight in, without the challenge.
it('lets the admin in without two-factor after the reset when the setting does not require it', function () {
    $this->artisan('buza:reset-2fa', ['username' => 'duena'])
        ->expectsConfirmation(RESET_QUESTION, 'yes')
        ->doesntExpectOutputToContain('deberá configurar la verificación en dos pasos')
        ->assertSuccessful();

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura'])
        ->assertRedirect('/');
    $this->get(gestion('/'))->assertOk();
});

it('sets a temporary password with --temp-password', function () {
    $this->artisan('buza:reset-2fa', ['username' => 'duena', '--temp-password' => true])
        ->expectsConfirmation(RESET_WITH_PASSWORD_QUESTION, 'yes')
        ->expectsOutputToContain('Contraseña temporal (se muestra una sola vez)')
        ->assertSuccessful();

    $admin = $this->admin->fresh();
    expect($admin->two_factor_secret)->toBeNull()
        ->and($admin->must_change_password)->toBeTrue()
        ->and(Hash::check('contrasena-segura', $admin->password))->toBeFalse();
});

it('changes nothing when the confirmation is declined', function () {
    $this->artisan('buza:reset-2fa', ['username' => 'duena'])
        ->expectsConfirmation(RESET_QUESTION, 'no')
        ->expectsOutputToContain('Cancelado')
        ->assertFailed();

    expect($this->admin->fresh()->hasConfirmedTwoFactor())->toBeTrue()
        ->and(LoginLog::count())->toBe(0);
});

it('changes nothing when run without interaction', function () {
    // Artisan::call does not mock the console: confirm() answers its default (no).
    expect(Artisan::call('buza:reset-2fa', ['username' => 'duena', '--no-interaction' => true]))->toBe(1);

    expect($this->admin->fresh()->hasConfirmedTwoFactor())->toBeTrue();
});

it('fails for an unknown username', function () {
    $this->artisan('buza:reset-2fa', ['username' => 'nadie'])
        ->expectsOutputToContain('No existe el usuario nadie')
        ->assertFailed();
});

it('does nothing for a user without two-factor', function () {
    User::factory()->create(['username' => 'cajero']);

    $this->artisan('buza:reset-2fa', ['username' => 'cajero'])
        ->expectsOutputToContain('no tiene verificación en dos pasos')
        ->assertSuccessful();

    expect(LoginLog::count())->toBe(0);
});

it('accepts two_factor_reset in the event check constraint', function () {
    expect(fn () => DB::table('login_logs')->insert([
        'username' => 'x', 'event' => 'two_factor_reset', 'ip' => '', 'created_at' => now(),
    ]))->not->toThrow(Exception::class);
});
