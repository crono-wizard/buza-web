<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/*
 * AUT-03: TOTP two-factor, mandatory for admin and optional for staff.
 */

const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);
});

/** Acts as the user with a recently confirmed password (Fortify's two-factor routes require it). */
function actingWithConfirmedPassword(User $user)
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

function currentOtp(string $secret = TOTP_SECRET): string
{
    return (new Google2FA)->getCurrentOtp($secret);
}

function decryptedSecret(User $user): string
{
    return Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
}

/** Logs in with the password and leaves the user at the two-factor challenge. */
function startChallenge(string $username)
{
    return test()->post(gestion('/login'), ['username' => $username, 'password' => 'contrasena-segura'])
        ->assertRedirect(gestion('/two-factor-challenge'));
}

describe('mandatory for admins', function () {
    it('redirects an admin without two-factor to the setup screen', function () {
        $this->actingAs(User::factory()->admin()->create())
            ->get(gestion('/'))
            ->assertRedirect(gestion('/seguridad/2fa'));
    });

    it('redirects an admin with unconfirmed two-factor to the setup screen', function () {
        $admin = User::factory()->admin()->create([
            'two_factor_secret' => encrypt(TOTP_SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(['code-one'])),
        ]);

        $this->actingAs($admin)->get(gestion('/'))->assertRedirect(gestion('/seguridad/2fa'));
    });

    it('lets an admin without two-factor reach setup, password and logout routes', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(gestion('/seguridad/2fa'))->assertRedirect(gestion('/user/confirm-password'));
        $this->actingAs($admin)->get(gestion('/user/confirm-password'))->assertOk();
        actingWithConfirmedPassword($admin)->get(gestion('/seguridad/2fa'))->assertOk();
        $this->actingAs($admin)->get(gestion('/contrasena'))->assertOk();
        $this->actingAs($admin)->post(gestion('/logout'))->assertRedirect('/login');
    });

    it('sends an admin with a temporary password to change it first', function () {
        $this->actingAs(User::factory()->admin()->mustChangePassword()->create())
            ->get(gestion('/seguridad/2fa'))
            ->assertRedirect(gestion('/contrasena'));
    });

    it('lets an admin with confirmed two-factor in', function () {
        $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
            ->get(gestion('/'))
            ->assertOk();
    });

    it('does not require two-factor from staff', function () {
        $this->actingAs(User::factory()->create())->get(gestion('/'))->assertOk();
    });
});

describe('setup', function () {
    it('asks for the password before showing the setup screen', function () {
        $this->actingAs(User::factory()->create())
            ->get(gestion('/seguridad/2fa'))
            ->assertRedirect(gestion('/user/confirm-password'));
    });

    it('shows the confirm password screen', function () {
        $this->actingAs(User::factory()->create())
            ->get(gestion('/user/confirm-password'))
            ->assertOk()
            ->assertSee('Confirmar contraseña')
            ->assertSee('name="password"', false);
    });

    it('rejects a wrong password confirmation in Spanish', function () {
        $this->actingAs(User::factory()->create())
            ->from(gestion('/user/confirm-password'))
            ->post(gestion('/user/confirm-password'), ['password' => 'incorrecta'])
            ->assertSessionHasErrors(['password' => 'La contraseña es incorrecta.']);
    });

    it('shows the activate button when two-factor is off', function () {
        actingWithConfirmedPassword(User::factory()->admin()->create())
            ->get(gestion('/seguridad/2fa'))
            ->assertOk()
            ->assertSee('Los administradores deben activar')
            ->assertSee('action="'.gestion('/user/two-factor-authentication').'"', false);
    });

    it('enables two-factor and shows the QR code as a data URI and the manual key', function () {
        $admin = User::factory()->admin()->create();

        actingWithConfirmedPassword($admin)
            ->from(gestion('/seguridad/2fa'))
            ->post(gestion('/user/two-factor-authentication'))
            ->assertRedirect(gestion('/seguridad/2fa'));

        $admin->refresh();
        expect($admin->two_factor_secret)->not->toBeNull()
            ->and($admin->two_factor_confirmed_at)->toBeNull();

        $secret = decryptedSecret($admin);

        actingWithConfirmedPassword($admin)
            ->get(gestion('/seguridad/2fa'))
            ->assertOk()
            ->assertSee('src="data:image/svg+xml;base64,', false)
            ->assertSee(trim(chunk_split($secret, 4, ' ')))
            ->assertSee('action="'.gestion('/user/confirmed-two-factor-authentication').'"', false);
    });

    it('confirms two-factor with a valid TOTP code and shows the recovery codes once', function () {
        $admin = User::factory()->admin()->create();
        actingWithConfirmedPassword($admin)->post(gestion('/user/two-factor-authentication'));
        $secret = decryptedSecret($admin);

        actingWithConfirmedPassword($admin)
            ->from(gestion('/seguridad/2fa'))
            ->post(gestion('/user/confirmed-two-factor-authentication'), ['code' => currentOtp($secret)])
            ->assertRedirect(gestion('/seguridad/2fa'));

        expect($admin->fresh()->hasConfirmedTwoFactor())->toBeTrue();

        $codes = $admin->fresh()->recoveryCodes();

        actingWithConfirmedPassword($admin)
            ->withSession(['status' => Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED])
            ->get(gestion('/seguridad/2fa'))
            ->assertSee('La verificación en dos pasos está activa.')
            ->assertSee($codes[0])
            ->assertDontSee('data:image/svg+xml', false);

        actingWithConfirmedPassword($admin)->get(gestion('/seguridad/2fa'))->assertDontSee($codes[0]);
        actingWithConfirmedPassword($admin)->get(gestion('/'))->assertOk();
    });

    it('rejects an invalid TOTP code on confirmation', function () {
        $admin = User::factory()->admin()->create();
        actingWithConfirmedPassword($admin)->post(gestion('/user/two-factor-authentication'));

        actingWithConfirmedPassword($admin)
            ->from(gestion('/seguridad/2fa'))
            ->post(gestion('/user/confirmed-two-factor-authentication'), ['code' => '000000'])
            ->assertRedirect(gestion('/seguridad/2fa'))
            ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', ['code' => 'El código no es válido.']);

        expect($admin->fresh()->two_factor_confirmed_at)->toBeNull();

        actingWithConfirmedPassword($admin)->get(gestion('/'))->assertRedirect(gestion('/seguridad/2fa'));
    });

    it('requires a recent password confirmation to enable two-factor', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(gestion('/seguridad/2fa'))
            ->post(gestion('/user/two-factor-authentication'))
            ->assertRedirect(gestion('/user/confirm-password'));

        expect($user->fresh()->two_factor_secret)->toBeNull();
    });
});

describe('recovery codes', function () {
    it('regenerates the recovery codes and shows the new ones', function () {
        $admin = User::factory()->admin()->withTwoFactor()->create();
        $old = $admin->recoveryCodes();

        actingWithConfirmedPassword($admin)
            ->from(gestion('/seguridad/2fa'))
            ->post(gestion('/user/two-factor-recovery-codes'))
            ->assertRedirect(gestion('/seguridad/2fa'))
            ->assertSessionHas('status', Fortify::RECOVERY_CODES_GENERATED);

        $new = $admin->fresh()->recoveryCodes();
        expect($new)->toHaveCount(8)->not->toContain($old[0]);

        actingWithConfirmedPassword($admin)
            ->withSession(['status' => Fortify::RECOVERY_CODES_GENERATED])
            ->get(gestion('/seguridad/2fa'))
            ->assertSee('Los anteriores ya no sirven.')
            ->assertSee($new[0]);
    });
});

describe('disabling', function () {
    it('does not let an admin disable their two-factor', function () {
        $admin = User::factory()->admin()->withTwoFactor()->create();

        actingWithConfirmedPassword($admin)
            ->delete(gestion('/user/two-factor-authentication'))
            ->assertForbidden();

        expect($admin->fresh()->hasConfirmedTwoFactor())->toBeTrue();

        actingWithConfirmedPassword($admin)
            ->get(gestion('/seguridad/2fa'))
            ->assertDontSee('Desactivar verificación en dos pasos');
    });

    it('lets staff disable their two-factor', function () {
        $staff = User::factory()->withTwoFactor()->create();

        actingWithConfirmedPassword($staff)
            ->get(gestion('/seguridad/2fa'))
            ->assertSee('Desactivar verificación en dos pasos');

        actingWithConfirmedPassword($staff)
            ->from(gestion('/seguridad/2fa'))
            ->delete(gestion('/user/two-factor-authentication'))
            ->assertRedirect(gestion('/seguridad/2fa'));

        $staff->refresh();
        expect($staff->two_factor_secret)->toBeNull()
            ->and($staff->two_factor_recovery_codes)->toBeNull()
            ->and($staff->two_factor_confirmed_at)->toBeNull();
    });
});

describe('challenge', function () {
    beforeEach(function () {
        $this->admin = User::factory()->admin()->withTwoFactor(TOTP_SECRET)->create([
            'username' => 'admin',
            'password' => 'contrasena-segura',
        ]);
    });

    it('shows the challenge with the code and recovery code inputs', function () {
        startChallenge('admin');

        $this->get(gestion('/two-factor-challenge'))
            ->assertOk()
            ->assertSee('x-data="twoFactorChallenge"', false)
            ->assertSee('name="code"', false)
            ->assertSee('name="recovery_code"', false);
    });

    it('completes the login with a valid TOTP code', function () {
        startChallenge('admin');
        $this->assertGuest();

        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])->assertRedirect('/');

        $this->assertAuthenticatedAs($this->admin);
        $this->get(gestion('/'))->assertOk();
    });

    it('rejects an invalid TOTP code and logs two_factor_failed', function () {
        startChallenge('admin');

        $this->post(gestion('/two-factor-challenge'), ['code' => '000000'])
            ->assertRedirect(gestion('/two-factor-challenge'))
            ->assertSessionHasErrors(['code' => 'El código no es válido.']);

        $this->assertGuest();
        expect(LoginLog::where('event', LoginEvent::TwoFactorFailed)->sole())
            ->user_id->toBe($this->admin->id)
            ->username->toBe('admin');
    });

    it('completes the login with a recovery code that then stops working', function () {
        startChallenge('admin');

        $this->post(gestion('/two-factor-challenge'), ['recovery_code' => 'recovery-code-one'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($this->admin);

        $codes = $this->admin->fresh()->recoveryCodes();
        expect($codes)->not->toContain('recovery-code-one')->toContain('recovery-code-two');

        $this->post(gestion('/logout'));
        startChallenge('admin');

        $this->post(gestion('/two-factor-challenge'), ['recovery_code' => 'recovery-code-one'])
            ->assertRedirect(gestion('/two-factor-challenge'))
            ->assertSessionHasErrors(['recovery_code' => 'El código de recuperación no es válido.']);
        $this->assertGuest();
    });

    it('reopens the challenge in recovery mode after a failed recovery code', function () {
        startChallenge('admin');

        $this->post(gestion('/two-factor-challenge'), ['recovery_code' => 'no-existe'])
            ->assertRedirect(gestion('/two-factor-challenge'));

        $this->get(gestion('/two-factor-challenge'))->assertSee('data-recovery="true"', false);
    });

    it('throttles the challenge to 5 attempts per minute with a Spanish message', function () {
        startChallenge('admin');

        foreach (range(1, 5) as $attempt) {
            $this->post(gestion('/two-factor-challenge'), ['code' => '000000'])
                ->assertSessionHasErrors(['code' => 'El código no es válido.']);
        }

        // Even a valid code is rejected while throttled.
        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])
            ->assertRedirect(gestion('/two-factor-challenge'))
            ->assertSessionHasErrors(['code' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->admin);
    });

    it('keeps the challenge throttle for the user across new logins', function () {
        startChallenge('admin');
        foreach (range(1, 5) as $attempt) {
            $this->post(gestion('/two-factor-challenge'), ['code' => '000000']);
        }

        // A fresh password login (new session, other IP) does not reset the counter.
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
        startChallenge('admin');

        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])
            ->assertSessionHasErrors(['code' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.']);
        $this->assertGuest();
    });
});
