<?php

use App\Actions\Users\DeactivateUser;
use App\Actions\Users\UpdateUser;
use App\Enums\LoginEvent;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\LoginLog;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/*
 * USR-01..USR-04, USR-06, HU-20 CA1: user administration (admin, Administración mode).
 */

beforeEach(function () {
    $this->admin = adminUser(['username' => 'duena']);
    $this->padel = Branch::factory()->create(['name' => 'Pádel']);
    $this->reforma = Branch::factory()->create(['name' => 'Reforma']);
    $this->actingAs($this->admin);
});

function userForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ana López',
        'username' => ' Ana.Lopez ',
        'email' => '',
        'role' => 'staff',
        'branch_ids' => [test()->padel->id, test()->reforma->id],
        'can_record_cash_movements' => '1',
    ], $overrides);
}

describe('listing', function () {
    it('lists users with role, branches, permission, 2FA and last access', function () {
        User::factory()->forBranches($this->padel)->canRecordCashMovements()
            ->create(['name' => 'Ana López', 'last_login_at' => '2026-11-30 18:05:00']);
        User::factory()->inactive()->forBranches($this->reforma)->create(['name' => 'Beto']);

        $response = $this->get(gestion('/admin/usuarios'))->assertOk()
            ->assertSee('Ana López')->assertSee('Staff')->assertSee('Pádel')->assertSee('Movimientos de efectivo')
            ->assertSee('30/11/2026 18:05')
            ->assertSee('Beto')->assertSee('Inactivo')
            ->assertSee('2FA activa');

        expectNoInlineCode($response->getContent());
    });
});

describe('creating (USR-01, USR-02, USR-06, HU-20 CA1)', function () {
    it('shows the form', function () {
        $response = $this->get(gestion('/admin/usuarios/crear'))->assertOk()
            ->assertSee('Nuevo usuario')->assertSee('Pádel')->assertSee('Reforma');

        expectNoInlineCode($response->getContent());
    });

    it('creates a staff user with branches, permission and a temporary password shown once', function () {
        $response = $this->post(gestion('/admin/usuarios'), userForm());

        $user = User::where('username', 'ana.lopez')->sole();
        $password = session('temporary_password');

        $response->assertRedirect(route('admin.users.edit', $user))->assertSessionHas('status', 'Se creó el usuario ana.lopez.');
        expect($user)
            ->role->toBe(Role::Staff)
            ->email->toBeNull()
            ->is_active->toBeTrue()
            ->must_change_password->toBeTrue()
            ->can_record_cash_movements->toBeTrue()
            ->and($user->branches->pluck('id')->sort()->values()->all())->toBe([$this->padel->id, $this->reforma->id])
            ->and($password)->toBeString()->toHaveLength(14)
            ->and(Hash::check($password, $user->password))->toBeTrue();

        $this->get(gestion("/admin/usuarios/{$user->id}/editar"))->assertSee($password)->assertSee('se muestra una sola vez');
        $this->get(gestion("/admin/usuarios/{$user->id}/editar"))->assertDontSee($password);
    });

    it('lets the new user log in and forces the password change', function () {
        $this->post(gestion('/admin/usuarios'), userForm(['branch_ids' => [$this->padel->id]]));
        $password = session('temporary_password');
        auth()->logout();

        $this->post(gestion('/login'), ['username' => 'ana.lopez', 'password' => $password]);

        $this->get(gestion('/'))->assertRedirect(route('password.change'));
    });

    it('creates an admin without branches nor the cash permission', function () {
        $this->post(gestion('/admin/usuarios'), userForm(['role' => 'admin', 'username' => 'socio']));

        $user = User::where('username', 'socio')->sole();
        expect($user->role)->toBe(Role::Admin)
            ->and($user->can_record_cash_movements)->toBeFalse()
            ->and($user->branches()->count())->toBe(0);
    });

    it('requires at least one branch for staff', function () {
        $this->post(gestion('/admin/usuarios'), userForm(['branch_ids' => []]))
            ->assertSessionHasErrors(['branch_ids' => 'Asigna al menos una sucursal al staff.']);

        expect(User::where('username', 'ana.lopez')->exists())->toBeFalse();
    });

    it('validates the fields', function (array $overrides, string $field) {
        User::factory()->create(['username' => 'tomado', 'email' => 'tomado@buza.click']);

        $this->post(gestion('/admin/usuarios'), userForm($overrides))->assertSessionHasErrors($field);
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'bad username' => [['username' => 'con espacio'], 'username'],
        'short username' => [['username' => 'ab'], 'username'],
        'taken username' => [['username' => 'TOMADO'], 'username'],
        'bad email' => [['email' => 'no-es-correo'], 'email'],
        'taken email' => [['email' => 'Tomado@buza.click'], 'email'],
        'unknown role' => [['role' => 'root'], 'role'],
        'unknown branch' => [['branch_ids' => [999999]], 'branch_ids.0'],
    ]);
});

describe('editing (USR-02, USR-06)', function () {
    beforeEach(function () {
        $this->staff = User::factory()->forBranches($this->padel)->create(['username' => 'ana']);
    });

    it('updates data, branches and permission', function () {
        $this->get(gestion("/admin/usuarios/{$this->staff->id}/editar"))->assertOk()->assertSee('ana');

        $this->put(gestion("/admin/usuarios/{$this->staff->id}"), userForm([
            'username' => 'ana', 'name' => 'Ana María', 'branch_ids' => [$this->reforma->id], 'can_record_cash_movements' => '0',
        ]))->assertRedirect(route('admin.users.edit', $this->staff))->assertSessionHas('status', 'Se guardaron los cambios.');

        $staff = $this->staff->fresh();
        expect($staff->name)->toBe('Ana María')
            ->and($staff->can_record_cash_movements)->toBeFalse()
            ->and($staff->branches->pluck('id')->all())->toBe([$this->reforma->id]);
    });

    it('promotes staff to admin and drops their branches and permission', function () {
        $this->put(gestion("/admin/usuarios/{$this->staff->id}"), userForm(['username' => 'ana', 'role' => 'admin']));

        $staff = $this->staff->fresh();
        expect($staff->role)->toBe(Role::Admin)
            ->and($staff->branches()->count())->toBe(0)
            ->and($staff->can_record_cash_movements)->toBeFalse();
    });

    it('requires a branch when demoting an admin to staff', function () {
        $other = adminUser();

        $this->put(gestion("/admin/usuarios/{$other->id}"), userForm(['username' => $other->username, 'branch_ids' => []]))
            ->assertSessionHasErrors('branch_ids');

        expect($other->fresh()->role)->toBe(Role::Admin);
    });

    it('demotes another admin while one admin remains', function () {
        $other = adminUser();

        $this->put(gestion("/admin/usuarios/{$other->id}"), userForm(['username' => $other->username]))->assertSessionHasNoErrors();

        expect($other->fresh()->role)->toBe(Role::Staff);
    });

    it('does not let an admin remove their own admin role', function () {
        $this->put(gestion("/admin/usuarios/{$this->admin->id}"), userForm(['username' => 'duena']))
            ->assertSessionHasErrors(['role' => 'No puedes quitarte el rol de administrador.']);

        expect($this->admin->fresh()->role)->toBe(Role::Admin);
    });

    it('lets an admin edit their own name', function () {
        $this->put(gestion("/admin/usuarios/{$this->admin->id}"), userForm(['username' => 'duena', 'role' => 'admin', 'name' => 'La Dueña']))
            ->assertSessionHasNoErrors();

        expect($this->admin->fresh()->name)->toBe('La Dueña');
    });

    it('ignores fields that are not editable', function () {
        $this->put(gestion("/admin/usuarios/{$this->staff->id}"), userForm([
            'username' => 'ana', 'is_active' => '0', 'must_change_password' => '1', 'password' => 'otra-contrasena',
        ]));

        expect($this->staff->fresh())->is_active->toBeTrue()->must_change_password->toBeFalse();
    });
});

describe('deactivating and reactivating (USR-03, AUT-09)', function () {
    it('deactivates a user, closing sessions and trusted devices', function () {
        $staff = User::factory()->forBranches($this->padel)->create(['username' => 'ana']);
        sessionRowFor($staff);
        TrustedDevice::factory()->for($staff)->create();

        $this->patch(gestion("/admin/usuarios/{$staff->id}/estado"))
            ->assertRedirect(route('admin.users.edit', $staff))
            ->assertSessionHas('status', 'Se desactivó a ana y se cerraron sus sesiones.');

        expect($staff->fresh()->is_active)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(0)
            ->and($staff->trustedDevices()->count())->toBe(0);
    });

    it('reactivates a user', function () {
        $staff = User::factory()->inactive()->forBranches($this->padel)->create(['username' => 'ana']);

        $this->patch(gestion("/admin/usuarios/{$staff->id}/estado"))->assertSessionHas('status', 'Se reactivó a ana.');

        expect($staff->fresh()->is_active)->toBeTrue();
    });

    it('does not let an admin deactivate themselves', function () {
        $this->get(gestion("/admin/usuarios/{$this->admin->id}/editar"))->assertDontSee('Desactivar');
        $this->patch(gestion("/admin/usuarios/{$this->admin->id}/estado"))->assertForbidden();

        expect($this->admin->fresh()->is_active)->toBeTrue();
    });

    it('deactivates another admin while one admin remains', function () {
        $other = adminUser();

        $this->patch(gestion("/admin/usuarios/{$other->id}/estado"))->assertSessionHasNoErrors();

        expect($other->fresh()->is_active)->toBeFalse();
    });
});

describe('never without an active admin (USR-03)', function () {
    it('refuses to deactivate the last active admin', function () {
        // The acting admin is deactivated directly so another admin is the last one.
        $last = adminUser();
        $this->admin->forceFill(['is_active' => false])->save();

        expect(fn () => app(DeactivateUser::class)->handle($last))
            ->toThrow(ValidationException::class, 'Debe quedar al menos un administrador activo.');
        expect($last->fresh()->is_active)->toBeTrue();
    });

    it('refuses to demote the last active admin', function () {
        $last = adminUser();
        $this->admin->forceFill(['is_active' => false])->save();

        expect(fn () => app(UpdateUser::class)->handle($last, [
            'name' => $last->name, 'username' => $last->username, 'email' => null,
            'role' => Role::Staff, 'branch_ids' => [$this->padel->id], 'can_record_cash_movements' => false,
        ]))->toThrow(ValidationException::class, 'Debe quedar al menos un administrador activo.');

        expect($last->fresh()->role)->toBe(Role::Admin);
    });

    it('does not count inactive admins', function () {
        adminUser()->forceFill(['is_active' => false])->save();

        // Only the acting admin is active: they cannot be removed.
        expect(fn () => app(DeactivateUser::class)->handle($this->admin))
            ->toThrow(ValidationException::class, 'Debe quedar al menos un administrador activo.');
    });
});

describe('resets (USR-04)', function () {
    it('resets the password with a temporary one shown once and logs the admin as the source', function () {
        $staff = User::factory()->forBranches($this->padel)->create(['username' => 'ana']);
        sessionRowFor($staff);

        $this->post(gestion("/admin/usuarios/{$staff->id}/restablecer-contrasena"))
            ->assertRedirect(route('admin.users.edit', $staff))
            ->assertSessionHas('status', 'Se restableció la contraseña de ana.');

        $password = session('temporary_password');
        expect(Hash::check($password, $staff->fresh()->password))->toBeTrue()
            ->and($staff->fresh()->must_change_password)->toBeTrue()
            ->and(DB::table('sessions')->where('user_id', $staff->id)->count())->toBe(0)
            ->and(LoginLog::where('event', LoginEvent::PasswordReset)->sole())
            ->user_id->toBe($staff->id)
            ->user_agent->toBe('admin: duena');
    });

    it('resets two-factor and logs the admin as the source', function () {
        $other = adminUser(['username' => 'socio']);

        $this->get(gestion("/admin/usuarios/{$other->id}/editar"))->assertSee('Quitar verificación en dos pasos');

        $this->post(gestion("/admin/usuarios/{$other->id}/quitar-2fa"))
            ->assertSessionHas('status', 'Se quitó la verificación en dos pasos de socio y se cerraron sus sesiones.');

        expect($other->fresh()->two_factor_secret)->toBeNull()
            ->and(LoginLog::where('event', LoginEvent::TwoFactorReset)->sole()->user_agent)->toBe('admin: duena');
    });

    it('does not offer a two-factor reset to a user without it', function () {
        $staff = User::factory()->forBranches($this->padel)->create();

        $this->get(gestion("/admin/usuarios/{$staff->id}/editar"))->assertDontSee('Quitar verificación en dos pasos');
        $this->post(gestion("/admin/usuarios/{$staff->id}/quitar-2fa"))->assertForbidden();
    });

    it('does not let an admin reset their own password or two-factor', function () {
        $this->post(gestion("/admin/usuarios/{$this->admin->id}/restablecer-contrasena"))->assertForbidden();
        $this->post(gestion("/admin/usuarios/{$this->admin->id}/quitar-2fa"))->assertForbidden();

        expect($this->admin->fresh()->two_factor_secret)->not->toBeNull();
    });

    it('asks for confirmation without inline code', function () {
        $staff = User::factory()->forBranches($this->padel)->create(['username' => 'ana']);

        $response = $this->get(gestion("/admin/usuarios/{$staff->id}/editar"))
            ->assertSee('x-data="confirmSubmit"', false)
            ->assertSee('data-confirm="¿Desactivar a ana? Se cerrarán sus sesiones."', false);

        expectNoInlineCode($response->getContent());
    });
});

describe('access', function () {
    it('keeps staff out', function () {
        $staff = User::factory()->forBranches($this->padel)->create();
        $target = User::factory()->forBranches($this->padel)->create();

        $this->actingAs($staff);
        $this->get(gestion('/admin/usuarios'))->assertForbidden();
        $this->post(gestion('/admin/usuarios'), userForm())->assertForbidden();
        $this->put(gestion("/admin/usuarios/{$target->id}"), userForm())->assertForbidden();
        $this->post(gestion("/admin/usuarios/{$target->id}/restablecer-contrasena"))->assertForbidden();
        $this->patch(gestion("/admin/usuarios/{$target->id}/estado"))->assertForbidden();

        expect($target->fresh()->is_active)->toBeTrue();
    });

    it('requires login', function () {
        auth()->logout();

        $this->get(gestion('/admin/usuarios'))->assertRedirect(route('login'));
    });

    it('has no delete route', function () {
        $staff = User::factory()->forBranches($this->padel)->create();

        $this->delete(gestion("/admin/usuarios/{$staff->id}"))->assertStatus(405);
    });
});
