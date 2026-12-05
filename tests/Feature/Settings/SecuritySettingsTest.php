<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Settings\Settings;

/*
 * AUT-03, P-44: "Exigir verificación en dos pasos a administradores", off by
 * default. Ajustes > Seguridad, admin only, behind a password confirmation.
 */

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);
});

describe('screen', function () {
    it('is off by default', function () {
        expect(app(Settings::class)->requireAdminTwoFactor())->toBeFalse();

        $response = actingWithConfirmedPassword(adminUser())->get(gestion('/admin/ajustes/seguridad'))->assertOk()
            ->assertSee('Exigir verificación en dos pasos a administradores')
            ->assertDontSee('name="require_admin_two_factor" value="1" checked', false);
        expectNoInlineCode($response->getContent());
    });

    it('asks for the password first, then shows the screen and saves', function () {
        $admin = adminUser(['password' => 'contrasena-segura-1']);

        $this->actingAs($admin)->get(gestion('/admin/ajustes/seguridad'))->assertRedirect(gestion('/user/confirm-password'));
        $this->actingAs($admin)->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '1'])
            ->assertRedirect(gestion('/user/confirm-password'));
        expect(app(Settings::class)->requireAdminTwoFactor())->toBeFalse();

        $this->post(gestion('/user/confirm-password'), ['password' => 'contrasena-segura-1'])
            ->assertRedirect(gestion('/admin/ajustes/seguridad'));
        $this->get(gestion('/admin/ajustes/seguridad'))->assertOk();
        $this->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '1'])
            ->assertRedirect(route('admin.settings.security.edit'))
            ->assertSessionHas('status', 'Ajustes de seguridad guardados.');

        expect(app(Settings::class)->requireAdminTwoFactor())->toBeTrue();
    });

    it('warns which active admins have no two-factor', function () {
        User::factory()->admin()->create(['name' => 'Socia sin 2FA']);
        User::factory()->admin()->inactive()->create(['name' => 'Exsocia']);

        // The current admin (Dueña) has two-factor: only Socia is listed.
        actingWithConfirmedPassword(adminUser(['name' => 'Dueña']))->get(gestion('/admin/ajustes/seguridad'))
            ->assertViewHas('adminsWithoutTwoFactor', fn ($names) => $names->all() === ['Socia sin 2FA'])
            ->assertSee('1 administrador no tiene')
            ->assertSeeText('(Socia sin 2FA).')
            ->assertDontSee('Exsocia');
    });

    it('turns the setting off again with the unchecked box', function () {
        requireAdminTwoFactor();

        actingWithConfirmedPassword(adminUser())->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '0'])
            ->assertSessionHasNoErrors();

        expect(app(Settings::class)->requireAdminTwoFactor())->toBeFalse();
    });

    it('rejects a value that is not a boolean', function () {
        actingWithConfirmedPassword(adminUser())->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => 'tal vez'])
            ->assertSessionHasErrors('require_admin_two_factor');
    });

    it('keeps staff out', function () {
        actingWithConfirmedPassword(User::factory()->create())->get(gestion('/admin/ajustes/seguridad'))->assertForbidden();
        actingWithConfirmedPassword(User::factory()->create())->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '1'])
            ->assertForbidden();

        expect(app(Settings::class)->requireAdminTwoFactor())->toBeFalse();
    });
});

describe('activity log', function () {
    it('records the change with before and after', function () {
        $admin = adminUser();

        actingWithConfirmedPassword($admin)->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '1']);

        expect(ActivityLog::where('action', 'settings.security_updated')->sole())
            ->user_id->toBe($admin->id)
            ->subject_type->toBeNull()
            ->properties->toBe(['before' => ['admin_2fa_required' => false], 'after' => ['admin_2fa_required' => true]]);
    });

    it('records nothing when saved without changes', function () {
        actingWithConfirmedPassword(adminUser())->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '0']);

        expect(ActivityLog::where('action', 'settings.security_updated')->count())->toBe(0);
    });
});

describe('setting off (default)', function () {
    it('lets an admin without two-factor straight in', function () {
        User::factory()->admin()->create(['username' => 'duena', 'password' => 'contrasena-segura']);

        $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura'])->assertRedirect('/');
        $this->get(gestion('/'))->assertOk();
        $this->get(gestion('/admin/usuarios'))->assertOk();
    });

    it('still challenges an admin who has two-factor', function () {
        $admin = User::factory()->admin()->withTwoFactor(TOTP_SECRET)->create(['username' => 'duena', 'password' => 'contrasena-segura']);

        startChallenge('duena');
        $this->assertGuest();
        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])->assertRedirect('/');

        $this->assertAuthenticatedAs($admin);
    });

    it('lets an admin disable their own two-factor', function () {
        $admin = adminUser();

        actingWithConfirmedPassword($admin)->get(gestion('/seguridad/2fa'))
            ->assertSee('Desactivar verificación en dos pasos')
            ->assertDontSee('Los administradores deben activar');
        actingWithConfirmedPassword($admin)->from(gestion('/seguridad/2fa'))
            ->delete(gestion('/user/two-factor-authentication'))
            ->assertRedirect(gestion('/seguridad/2fa'));

        expect($admin->fresh()->hasConfirmedTwoFactor())->toBeFalse();
        $this->actingAs($admin->fresh())->get(gestion('/'))->assertOk();
    });
});

describe('setting on', function () {
    beforeEach(fn () => requireAdminTwoFactor());

    it('sends an admin without two-factor to set it up', function () {
        User::factory()->admin()->create(['username' => 'duena', 'password' => 'contrasena-segura']);

        $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura'])->assertRedirect('/');
        $this->get(gestion('/'))->assertRedirect(gestion('/seguridad/2fa'));
        $this->get(gestion('/admin/usuarios'))->assertRedirect(gestion('/seguridad/2fa'));
    });

    it('lets an admin with two-factor in after the challenge', function () {
        $admin = User::factory()->admin()->withTwoFactor(TOTP_SECRET)->create(['username' => 'duena', 'password' => 'contrasena-segura']);

        startChallenge('duena');
        $this->post(gestion('/two-factor-challenge'), ['code' => currentOtp()])->assertRedirect('/');

        $this->assertAuthenticatedAs($admin);
        $this->get(gestion('/'))->assertOk();
    });

    it('does not let an admin disable their own two-factor', function () {
        $admin = adminUser();

        actingWithConfirmedPassword($admin)->delete(gestion('/user/two-factor-authentication'))->assertForbidden();

        expect($admin->fresh()->hasConfirmedTwoFactor())->toBeTrue();
    });

    it('sends the admin who turned it on without two-factor to set it up at the next request', function () {
        requireAdminTwoFactor(false);
        $admin = User::factory()->admin()->create();

        actingWithConfirmedPassword($admin)->put(gestion('/admin/ajustes/seguridad'), ['require_admin_two_factor' => '1'])
            ->assertRedirect(route('admin.settings.security.edit'));

        actingWithConfirmedPassword($admin)->get(gestion('/admin/ajustes/seguridad'))->assertRedirect(gestion('/seguridad/2fa'));
        actingWithConfirmedPassword($admin)->get(gestion('/seguridad/2fa'))->assertOk()->assertSee('Los administradores deben activar');
    });
});

describe('staff, unchanged', function () {
    it('lets staff in without two-factor and disable it, with the setting on or off', function (bool $required) {
        requireAdminTwoFactor($required);

        $this->actingAs(User::factory()->create())->get(gestion('/'))->assertOk();

        $staff = User::factory()->withTwoFactor()->create();
        actingWithConfirmedPassword($staff)->from(gestion('/seguridad/2fa'))
            ->delete(gestion('/user/two-factor-authentication'))
            ->assertRedirect(gestion('/seguridad/2fa'));

        expect($staff->fresh()->hasConfirmedTwoFactor())->toBeFalse();
    })->with(['setting off' => false, 'setting on' => true]);
});
