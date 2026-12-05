<?php

use App\Actions\Users\SetTemporaryPassword;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
 * AUT-07, P-44: a new password has at least 12 characters for admins and 10
 * for staff. Existing passwords are not invalidated.
 */

beforeEach(function () {
    config(['auth.timebox_duration' => 0]);
});

function changeOwnPassword(User $user, string $password)
{
    return test()->actingAs($user)->from(gestion('/contrasena'))->put(gestion('/user/password'), [
        'current_password' => 'contrasena-actual',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

it('has a minimum length per role', function () {
    expect(Role::Admin->minPasswordLength())->toBe(12)
        ->and(Role::Staff->minPasswordLength())->toBe(10);
});

it('asks an admin for 12 characters when changing their own password', function (bool $temporary) {
    $admin = User::factory()->admin()->withTwoFactor()->create(['password' => 'contrasena-actual', 'must_change_password' => $temporary]);

    changeOwnPassword($admin, 'once-caract')->assertSessionHasErrors(['password' => 'El campo contraseña debe tener al menos 12 caracteres.']);
    expect(Hash::check('contrasena-actual', $admin->fresh()->password))->toBeTrue();

    changeOwnPassword($admin, 'doce-caracte')->assertSessionHasNoErrors();
    expect(Hash::check('doce-caracte', $admin->fresh()->password))->toBeTrue()
        ->and($admin->fresh()->must_change_password)->toBeFalse();
})->with(['own change' => false, 'temporary password' => true]);

it('keeps 10 characters for staff', function (bool $temporary) {
    $staff = User::factory()->create(['password' => 'contrasena-actual', 'must_change_password' => $temporary]);

    changeOwnPassword($staff, 'nueve-car')->assertSessionHasErrors('password');
    changeOwnPassword($staff, 'diez-carac')->assertSessionHasNoErrors();

    expect(Hash::check('diez-carac', $staff->fresh()->password))->toBeTrue();
})->with(['own change' => false, 'temporary password' => true]);

it('shows the minimum of the role on the change password screen', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())->get(gestion('/contrasena'))
        ->assertSee('minlength="12"', false)->assertSee('Mínimo 12 caracteres.');
    $this->actingAs(User::factory()->create())->get(gestion('/contrasena'))
        ->assertSee('minlength="10"', false)->assertSee('Mínimo 10 caracteres.');
});

it('gives temporary passwords (create and reset) at least the admin minimum', function () {
    expect(SetTemporaryPassword::LENGTH)->toBeGreaterThanOrEqual(Role::Admin->minPasswordLength())
        ->and(strlen(SetTemporaryPassword::generate()))->toBe(SetTemporaryPassword::LENGTH);
});

it('does not invalidate an existing shorter admin password', function () {
    User::factory()->admin()->create(['username' => 'duena', 'password' => 'diez-carac']);

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'diez-carac'])->assertRedirect('/');
    $this->get(gestion('/'))->assertOk();
});
