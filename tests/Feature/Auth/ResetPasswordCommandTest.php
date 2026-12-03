<?php

use App\Console\Commands\ResetPassword;
use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

/*
 * P-14 (2026-12-02): no password recovery by email. A forgotten password is
 * reset by an admin or from the server console with buza:reset-password.
 */

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);

    $this->admin = User::factory()->admin()->withTwoFactor()->create([
        'username' => 'duena',
        'password' => 'contrasena-segura',
    ]);
});

describe('buza:reset-password', function () {
    it('sets a temporary password, closes sessions, revokes devices and logs password_reset', function () {
        sessionRowFor($this->admin);
        TrustedDevice::factory()->for($this->admin)->count(2)->create();
        $otherDevice = TrustedDevice::factory()->create();
        $rememberToken = $this->admin->remember_token;
        $secret = $this->admin->two_factor_secret;

        $this->artisan('buza:reset-password', ['username' => 'DUENA'])
            ->expectsConfirmation(ResetPassword::QUESTION, 'yes')
            ->expectsOutputToContain('Se asignó una contraseña temporal a duena')
            ->expectsOutputToContain('Contraseña temporal (se muestra una sola vez)')
            ->expectsOutputToContain('La verificación en dos pasos no cambia')
            ->assertSuccessful();

        $admin = $this->admin->fresh();
        expect($admin->must_change_password)->toBeTrue()
            ->and(Hash::check('contrasena-segura', $admin->password))->toBeFalse()
            ->and($admin->remember_token)->not->toBe($rememberToken)
            ->and(DB::table('sessions')->where('user_id', $admin->id)->count())->toBe(0)
            ->and($admin->trustedDevices()->count())->toBe(0)
            ->and($otherDevice->fresh())->not->toBeNull()
            // Two-factor is left as it is.
            ->and($admin->two_factor_secret)->toBe($secret)
            ->and($admin->hasConfirmedTwoFactor())->toBeTrue();

        expect(LoginLog::sole())
            ->event->toBe(LoginEvent::PasswordReset)
            ->user_id->toBe($admin->id)
            ->username->toBe('duena')
            ->user_agent->toBe('consola: buza:reset-password');
    });

    it('prints a temporary password that works once and must be changed', function () {
        $this->artisan('buza:reset-password', ['username' => 'duena'])
            ->expectsConfirmation(ResetPassword::QUESTION, 'yes')
            ->assertSuccessful();

        // The printed password is random: set a known one with the same state.
        $this->admin->fresh()->forceFill(['password' => 'temporal-123'])->save();

        // Two-factor is still asked after the temporary password.
        $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'temporal-123'])
            ->assertRedirect(gestion('/two-factor-challenge'));
    });

    it('changes nothing when the confirmation is declined', function () {
        sessionRowFor($this->admin);
        TrustedDevice::factory()->for($this->admin)->create();

        $this->artisan('buza:reset-password', ['username' => 'duena'])
            ->expectsConfirmation(ResetPassword::QUESTION, 'no')
            ->expectsOutputToContain('Cancelado')
            ->assertFailed();

        $admin = $this->admin->fresh();
        expect(Hash::check('contrasena-segura', $admin->password))->toBeTrue()
            ->and($admin->must_change_password)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $admin->id)->count())->toBe(1)
            ->and($admin->trustedDevices()->count())->toBe(1)
            ->and(LoginLog::count())->toBe(0);
    });

    it('changes nothing when run without interaction', function () {
        // Artisan::call does not mock the console: confirm() answers its default (no).
        expect(Artisan::call('buza:reset-password', ['username' => 'duena', '--no-interaction' => true]))->toBe(1);

        expect(Hash::check('contrasena-segura', $this->admin->fresh()->password))->toBeTrue()
            ->and(LoginLog::count())->toBe(0);
    });

    it('fails for an unknown username', function () {
        $this->artisan('buza:reset-password', ['username' => 'nadie'])
            ->expectsOutputToContain('No existe el usuario nadie')
            ->assertFailed();

        expect(LoginLog::count())->toBe(0);
    });

    it('resets a staff user and warns when the user is inactive', function () {
        $staff = User::factory()->inactive()->create(['username' => 'cajero']);

        $this->artisan('buza:reset-password', ['username' => 'cajero'])
            ->expectsConfirmation(ResetPassword::QUESTION, 'yes')
            ->expectsOutputToContain('El usuario está desactivado')
            ->assertSuccessful();

        expect($staff->fresh()->must_change_password)->toBeTrue()
            ->and($staff->fresh()->is_active)->toBeFalse();
    });
});

describe('no recovery by email', function () {
    it('tells the user to ask the admin on the login screen', function () {
        $this->get(gestion('/login'))
            ->assertOk()
            ->assertSee('Si olvidaste tu contraseña, pide al administrador que la restablezca.')
            ->assertDontSee('¿Olvidaste tu contraseña?')
            ->assertDontSee('/recuperar');
    });

    it('has no recovery routes', function (string $method, string $path) {
        $this->call($method, gestion($path))->assertNotFound();
    })->with([
        ['GET', '/recuperar'],
        ['POST', '/recuperar'],
        ['GET', '/restablecer/token'],
        ['POST', '/restablecer'],
        ['GET', '/forgot-password'],
        ['POST', '/reset-password'],
    ]);

    it('registers no password reset route names', function (string $name) {
        expect(Route::has($name))->toBeFalse();
    })->with(['password.request', 'password.email', 'password.reset', 'password.update']);

    it('has no admins password broker', function () {
        expect(config('auth.passwords.admins'))->toBeNull()
            ->and(config('auth.providers.active_admins'))->toBeNull();
    });
});
