<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
 * AUT-07 (own password change) and AUT-08 (required change of a temporary password).
 */

beforeEach(function () {
    $this->user = User::factory()->mustChangePassword()->create(['password' => 'temporal-123']);
});

function changePassword(array $overrides = [])
{
    return test()->put(gestion('/user/password'), array_merge([
        'current_password' => 'temporal-123',
        'password' => 'nueva-contrasena',
        'password_confirmation' => 'nueva-contrasena',
    ], $overrides));
}

it('redirects to the password change screen before any other screen', function (string $path) {
    $this->actingAs($this->user)->get(gestion($path))->assertRedirect(gestion('/contrasena'));
})->with(['/', '/user/two-factor-qr-code', '/user/confirm-password']);

it('redirects to the password change screen right after login', function () {
    $this->post(gestion('/login'), ['username' => $this->user->username, 'password' => 'temporal-123'])
        ->assertRedirect('/');

    $this->get(gestion('/'))->assertRedirect(gestion('/contrasena'));
});

it('shows the required change screen with the option to log out', function () {
    $this->actingAs($this->user)
        ->get(gestion('/contrasena'))
        ->assertOk()
        ->assertSee('Tu contraseña es temporal')
        ->assertSee('name="current_password"', false)
        ->assertSee('Cerrar sesión')
        ->assertDontSee('Volver al inicio');
});

it('allows logging out while the change is pending', function () {
    $this->actingAs($this->user)->post(gestion('/logout'))->assertRedirect('/login');

    $this->assertGuest();
});

it('changes the password, clears the flag and goes home', function () {
    $this->actingAs($this->user);

    changePassword()
        ->assertRedirect(route('gestion.home'))
        ->assertSessionHas('status', 'Contraseña actualizada.');

    $user = $this->user->fresh();
    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('nueva-contrasena', $user->password))->toBeTrue();

    $this->get(gestion('/'))->assertOk()->assertSee('Contraseña actualizada.');
});

it('requires the current password', function () {
    $this->actingAs($this->user);

    changePassword(['current_password' => 'incorrecta'])
        ->assertSessionHasErrors(['current_password' => 'La contraseña es incorrecta.']);

    expect($this->user->fresh()->must_change_password)->toBeTrue();
});

it('requires at least ten characters', function () {
    $this->actingAs($this->user);

    changePassword(['password' => 'corta-123', 'password_confirmation' => 'corta-123'])
        ->assertSessionHasErrors(['password' => 'El campo contraseña debe tener al menos 10 caracteres.']);
});

it('requires a matching confirmation', function () {
    $this->actingAs($this->user);

    changePassword(['password_confirmation' => 'otra-contrasena'])
        ->assertSessionHasErrors(['password' => 'La confirmación de contraseña no coincide.']);
});

it('rejects reusing the temporary password', function () {
    $this->actingAs($this->user);

    changePassword(['password' => 'temporal-123', 'password_confirmation' => 'temporal-123'])
        ->assertSessionHasErrors('password');

    expect($this->user->fresh()->must_change_password)->toBeTrue();
});

it('lets a user change their own password voluntarily', function () {
    $user = User::factory()->create(['password' => 'temporal-123']);
    $this->actingAs($user);

    $this->get(gestion('/'))->assertSee('Cambiar contraseña');
    $this->get(gestion('/contrasena'))
        ->assertOk()
        ->assertDontSee('Tu contraseña es temporal')
        ->assertSee('Volver al inicio');

    changePassword()->assertRedirect(route('gestion.home'));
    expect(Hash::check('nueva-contrasena', $user->fresh()->password))->toBeTrue();
});

it('requires authentication to change the password', function () {
    $this->get(gestion('/contrasena'))->assertRedirect(gestion('/login'));
    changePassword()->assertRedirect(gestion('/login'));
});
