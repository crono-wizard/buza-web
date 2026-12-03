<?php

use App\Actions\Users\DeactivateUser;
use App\Actions\Users\SetTemporaryPassword;
use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/*
 * P-29: "Confiar en este dispositivo 30 días" for the two-factor challenge.
 */

const DEVICE_COOKIE = 'buza_trusted_device';

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);

    $this->user = User::factory()->withTwoFactor()->create([
        'username' => 'cajera',
        'password' => 'contrasena-segura',
    ]);
});

/** A valid trusted device of the user and the plain token its cookie holds. */
function trustedToken(User $user, array $attributes = []): string
{
    $token = Str::random(64);
    TrustedDevice::factory()->for($user)->withToken($token)->create($attributes);

    return $token;
}

function loginWithDevice(string $token, string $username = 'cajera', string $password = 'contrasena-segura')
{
    return test()->withCookie(DEVICE_COOKIE, $token)
        ->post(gestion('/login'), ['username' => $username, 'password' => $password]);
}

function passChallenge(array $data)
{
    return test()->post(gestion('/two-factor-challenge'), $data);
}

describe('trusting a device', function () {
    it('creates a device and a secure cookie when the box is ticked', function () {
        // Production marks it Secure even if SESSION_SECURE_COOKIE were missing.
        // Outside 'testing' the CSRF check runs, so it is skipped here.
        config(['session.secure' => false]);
        app()->detectEnvironment(fn () => 'production');
        $this->withoutMiddleware(ValidateCsrfToken::class);
        startChallenge('cajera');

        $response = passChallenge(['code' => currentOtp(), 'remember_device' => '1'])->assertRedirect('/');

        $device = TrustedDevice::sole();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === DEVICE_COOKIE);
        $token = $response->getCookie(DEVICE_COOKIE)->getValue();

        expect($device->user_id)->toBe($this->user->id)
            ->and($device->token_hash)->toMatch('/^[0-9a-f]{64}$/')
            ->and($device->token_hash)->toBe(hash('sha256', $token))
            ->and($device->token_hash)->not->toBe($token)
            ->and($device->ip)->toBe('127.0.0.1')
            ->and($device->user_agent)->toBe('Symfony')
            ->and($device->expires_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()))->toBeTrue()
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->isSecure())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('lax')
            ->and($cookie->getDomain())->toBeNull()
            ->and($cookie->getPath())->toBe('/')
            ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(30)->subMinute()->getTimestamp())
            // Encrypted by EncryptCookies: the raw value is not the token.
            ->and($cookie->getValue())->not->toContain($token);
    });

    it('does not mark the cookie secure in local development', function () {
        config(['session.secure' => false]);
        startChallenge('cajera');

        $response = passChallenge(['code' => currentOtp(), 'remember_device' => '1']);

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === DEVICE_COOKIE);
        expect($cookie->isSecure())->toBeFalse();
    });

    it('creates nothing without the box', function () {
        startChallenge('cajera');

        passChallenge(['code' => currentOtp()])->assertRedirect('/')->assertCookieMissing(DEVICE_COOKIE);

        expect(TrustedDevice::count())->toBe(0);
    });

    it('creates nothing with a wrong code', function () {
        startChallenge('cajera');

        passChallenge(['code' => '000000', 'remember_device' => '1'])->assertCookieMissing(DEVICE_COOKIE);

        expect(TrustedDevice::count())->toBe(0);
    });

    it('can trust the device after a recovery code', function () {
        startChallenge('cajera');

        passChallenge(['recovery_code' => 'recovery-code-one', 'remember_device' => '1'])
            ->assertRedirect('/')
            ->assertCookie(DEVICE_COOKIE);

        expect(TrustedDevice::count())->toBe(1);
    });

    it('replaces the device of the previous token held by the browser', function () {
        $other = User::factory()->create();
        $previous = trustedToken($other);
        startChallenge('cajera');

        test()->withCookie(DEVICE_COOKIE, $previous)
            ->post(gestion('/two-factor-challenge'), ['code' => currentOtp(), 'remember_device' => '1']);

        expect(TrustedDevice::sole()->user_id)->toBe($this->user->id);
    });

    it('shows the box on the challenge without inline code', function () {
        startChallenge('cajera');

        $response = $this->get(gestion('/two-factor-challenge'))
            ->assertOk()
            ->assertSee('name="remember_device"', false)
            ->assertSee('Confiar en este dispositivo 30 días');

        expectNoInlineCode($response->getContent());
    });
});

describe('skipping the challenge', function () {
    it('skips the challenge from a trusted device and logs it', function () {
        $token = trustedToken($this->user);

        loginWithDevice($token)->assertRedirect('/');

        $this->assertAuthenticatedAs($this->user);
        expect(TrustedDevice::sole()->last_used_at)->not->toBeNull()
            ->and(LoginLog::where('user_id', $this->user->id)->pluck('event')->all())
            ->toEqualCanonicalizing([LoginEvent::Success, LoginEvent::TrustedDeviceUsed]);
    });

    it('works end to end: trust, log out, log in without the code', function () {
        startChallenge('cajera');
        $token = passChallenge(['code' => currentOtp(), 'remember_device' => '1'])->getCookie(DEVICE_COOKIE)->getValue();
        $this->post(gestion('/logout'));

        loginWithDevice($token)->assertRedirect('/');

        $this->assertAuthenticatedAs($this->user);
    });

    it('always asks for the password', function () {
        $token = trustedToken($this->user);

        loginWithDevice($token, password: 'incorrecta')->assertSessionHasErrors('username');

        $this->assertGuest();
        expect(TrustedDevice::sole()->last_used_at)->toBeNull()
            ->and(LoginLog::where('event', LoginEvent::TrustedDeviceUsed)->count())->toBe(0);
    });

    it('keeps the login lock', function () {
        $token = trustedToken($this->user);

        foreach (range(1, 5) as $ignored) {
            loginWithDevice($token, password: 'incorrecta');
        }

        loginWithDevice($token)->assertSessionHasErrors(['username' => __('auth.throttle')]);
        $this->assertGuest();
    });

    it('asks for the code with a cookie of another user', function () {
        $other = User::factory()->withTwoFactor()->create();

        loginWithDevice(trustedToken($other))->assertRedirect(gestion('/two-factor-challenge'));

        $this->assertGuest();
    });

    it('asks for the code with an expired device', function () {
        $token = trustedToken($this->user, ['expires_at' => now()->subMinute()]);

        loginWithDevice($token)->assertRedirect(gestion('/two-factor-challenge'));
    });

    it('asks for the code with a revoked device', function () {
        $token = trustedToken($this->user);
        TrustedDevice::query()->delete();

        loginWithDevice($token)->assertRedirect(gestion('/two-factor-challenge'));
    });

    it('asks for the code with an unencrypted or altered cookie', function () {
        $token = trustedToken($this->user);

        $this->withUnencryptedCookie(DEVICE_COOKIE, $token)
            ->post(gestion('/login'), ['username' => 'cajera', 'password' => 'contrasena-segura'])
            ->assertRedirect(gestion('/two-factor-challenge'));

        loginWithDevice(substr($token, 0, -1).'x')->assertRedirect(gestion('/two-factor-challenge'));
    });

    it('does nothing for a user without two-factor', function () {
        $plain = User::factory()->create(['username' => 'sin2fa', 'password' => 'contrasena-segura']);

        loginWithDevice(trustedToken($plain), 'sin2fa')->assertRedirect('/');

        expect(LoginLog::where('event', LoginEvent::TrustedDeviceUsed)->count())->toBe(0);
    });
});

describe('revocation', function () {
    beforeEach(function () {
        $this->token = trustedToken($this->user);
        $this->otherDevice = TrustedDevice::factory()->create();
    });

    afterEach(function () {
        // Every case leaves the user without devices and the next login challenged,
        // without touching the devices of other users.
        expect($this->user->trustedDevices()->count())->toBe(0)
            ->and($this->otherDevice->fresh())->not->toBeNull();
    });

    it('revokes all devices on a password change', function () {
        $this->actingAs($this->user)->put(gestion('/user/password'), [
            'current_password' => 'contrasena-segura',
            'password' => 'nueva-contrasena',
            'password_confirmation' => 'nueva-contrasena',
        ])->assertSessionHasNoErrors();
    });

    it('revokes all devices on a password reset by email', function () {
        Notification::fake();
        $admin = User::factory()->admin()->withTwoFactor()->create(['email' => 'duena@example.com']);
        $this->user = $admin;
        $this->token = trustedToken($admin);

        $this->post(gestion('/restablecer'), [
            'token' => Password::broker('admins')->createToken($admin),
            'email' => 'duena@example.com',
            'password' => 'nueva-contrasena',
            'password_confirmation' => 'nueva-contrasena',
        ])->assertSessionHasNoErrors();
    });

    it('revokes all devices on a temporary password', function () {
        app(SetTemporaryPassword::class)->handle($this->user);
    });

    it('revokes all devices on buza:reset-2fa', function () {
        $this->artisan('buza:reset-2fa', ['username' => 'cajera'])
            ->expectsConfirmation('¿Quitar la verificación en dos pasos y cerrar sus sesiones?', 'yes')
            ->assertSuccessful();
    });

    it('revokes all devices on buza:reset-2fa even without two-factor', function () {
        $this->user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        $this->artisan('buza:reset-2fa', ['username' => 'cajera', '--temp-password' => true])
            ->expectsConfirmation('¿Quitar la verificación en dos pasos, asignar una contraseña temporal y cerrar sus sesiones?', 'yes')
            ->assertSuccessful();
    });

    it('revokes all devices when the user disables two-factor', function () {
        actingWithConfirmedPassword($this->user)
            ->delete(gestion('/user/two-factor-authentication'))
            ->assertRedirect();

        expect($this->user->fresh()->two_factor_secret)->toBeNull();
    });

    it('revokes all devices when the user is deactivated', function () {
        app(DeactivateUser::class)->handle($this->user);
    });

    it('challenges again after a revocation', function () {
        app(SetTemporaryPassword::class)->handle($this->user);
        $this->user->forceFill(['password' => 'contrasena-segura', 'must_change_password' => false])->save();

        loginWithDevice($this->token)->assertRedirect(gestion('/two-factor-challenge'));
    });
});

describe('security screen', function () {
    it('lists only the valid devices of the user and marks this one', function () {
        $token = trustedToken($this->user, ['user_agent' => 'Chrome en la tablet', 'ip' => '198.51.100.7']);
        trustedToken($this->user, ['user_agent' => 'Edge en la PC']);
        trustedToken($this->user, ['user_agent' => 'Navegador vencido', 'expires_at' => now()->subDay()]);
        TrustedDevice::factory()->create(['user_agent' => 'Navegador ajeno']);

        $response = actingWithConfirmedPassword($this->user)
            ->withCookie(DEVICE_COOKIE, $token)
            ->get(gestion('/seguridad/2fa'))
            ->assertOk()
            ->assertSee('Dispositivos de confianza')
            ->assertSee('Chrome en la tablet')
            ->assertSee('198.51.100.7')
            ->assertSee('Edge en la PC')
            ->assertSee('Este dispositivo')
            ->assertSee('Revocar todos')
            ->assertDontSee('Navegador vencido')
            ->assertDontSee('Navegador ajeno');

        expect(substr_count($response->getContent(), 'Este dispositivo'))->toBe(1);
        expectNoInlineCode($response->getContent());
    });

    it('says when there are no devices', function () {
        actingWithConfirmedPassword($this->user)
            ->get(gestion('/seguridad/2fa'))
            ->assertSee('No hay dispositivos de confianza.')
            ->assertDontSee('Revocar todos');
    });

    it('asks for the password before revoking', function () {
        $device = TrustedDevice::factory()->for($this->user)->create();

        $this->actingAs($this->user)
            ->delete(gestion("/seguridad/dispositivos/{$device->id}"))
            ->assertRedirect(gestion('/user/confirm-password'));

        expect($device->fresh())->not->toBeNull();
    });

    it('revokes one device', function () {
        $device = TrustedDevice::factory()->for($this->user)->create();
        $kept = TrustedDevice::factory()->for($this->user)->create();

        actingWithConfirmedPassword($this->user)
            ->delete(gestion("/seguridad/dispositivos/{$device->id}"))
            ->assertRedirect(gestion('/seguridad/2fa'))
            ->assertSessionHas('status', 'Se revocó el dispositivo.')
            ->assertCookieMissing(DEVICE_COOKIE);

        expect($device->fresh())->toBeNull()
            ->and($kept->fresh())->not->toBeNull();
    });

    it('forgets the cookie when revoking this device', function () {
        $token = trustedToken($this->user);

        $response = actingWithConfirmedPassword($this->user)
            ->withCookie(DEVICE_COOKIE, $token)
            ->delete(gestion('/seguridad/dispositivos/'.TrustedDevice::sole()->id));

        $response->assertCookieExpired(DEVICE_COOKIE);
    });

    it('does not let a user revoke a device of someone else', function () {
        $device = TrustedDevice::factory()->create();

        actingWithConfirmedPassword($this->user)
            ->delete(gestion("/seguridad/dispositivos/{$device->id}"))
            ->assertForbidden();

        expect($device->fresh())->not->toBeNull();
    });

    it('revokes all devices of the user only', function () {
        trustedToken($this->user);
        trustedToken($this->user);
        $other = TrustedDevice::factory()->create();

        actingWithConfirmedPassword($this->user)
            ->delete(gestion('/seguridad/dispositivos'))
            ->assertRedirect(gestion('/seguridad/2fa'))
            ->assertSessionHas('status', 'Se revocaron todos los dispositivos de confianza.')
            ->assertCookieExpired(DEVICE_COOKIE);

        expect($this->user->trustedDevices()->count())->toBe(0)
            ->and($other->fresh())->not->toBeNull();
    });
});

describe('data', function () {
    it('purges expired devices daily from an in-process task', function () {
        $expired = TrustedDevice::factory()->expired()->create();
        $valid = TrustedDevice::factory()->create();

        $event = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'prune-trusted-devices');

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('0 0 * * *');

        $event->run(app());

        expect($expired->fresh())->toBeNull()
            ->and($valid->fresh())->not->toBeNull();
    });

    it('accepts trusted_device_used in the login log and still rejects unknown events', function () {
        LoginLog::create(['username' => 'x', 'event' => LoginEvent::TrustedDeviceUsed, 'ip' => '127.0.0.1']);

        expect(fn () => DB::table('login_logs')->insert([
            'username' => 'x', 'event' => 'invented', 'ip' => '127.0.0.1', 'created_at' => now(),
        ]))->toThrow(QueryException::class);
    });

    it('deletes the devices with the user', function () {
        $device = TrustedDevice::factory()->create();

        $device->user->delete();

        expect($device->fresh())->toBeNull();
    });

    it('does not allow two devices with the same token hash', function () {
        $device = TrustedDevice::factory()->create();

        expect(fn () => TrustedDevice::factory()->create(['token_hash' => $device->token_hash]))
            ->toThrow(QueryException::class);
    });
});
