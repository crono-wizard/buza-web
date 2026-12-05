<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

/*
 * buza:create-admin: first admin from the server console, password typed interactively.
 */

function createAdmin(array $arguments = [], string $password = 'contrasena-segura', ?string $confirmation = null)
{
    return test()->artisan('buza:create-admin', array_merge([
        'username' => 'Duena',
        '--name' => 'Dueña BUZA',
        '--email' => 'Duena@Example.com',
    ], $arguments))
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', $password)
        ->expectsQuestion('Repite la contraseña', $confirmation ?? $password);
}

it('creates an active admin with the typed password', function () {
    requireAdminTwoFactor();

    createAdmin()
        ->expectsOutputToContain('Administrador duena creado.')
        ->expectsOutputToContain('deberá configurar la verificación en dos pasos')
        ->assertSuccessful();

    $admin = User::sole();
    expect($admin)
        ->username->toBe('duena')
        ->name->toBe('Dueña BUZA')
        ->email->toBe('duena@example.com')
        ->role->toBe(Role::Admin)
        ->is_active->toBeTrue()
        ->must_change_password->toBeFalse()
        ->two_factor_secret->toBeNull()
        ->and(Hash::check('contrasena-segura', $admin->password))->toBeTrue();
});

it('asks for the name and email when not given as options', function () {
    $this->artisan('buza:create-admin', ['username' => 'duena'])
        ->expectsQuestion('Nombre completo', 'Dueña BUZA')
        ->expectsQuestion('Correo (opcional, Enter para omitir)', 'duena@example.com')
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'contrasena-segura')
        ->expectsQuestion('Repite la contraseña', 'contrasena-segura')
        ->assertSuccessful();

    expect(User::sole()->email)->toBe('duena@example.com');
});

// P-30: the email is optional.
it('creates an admin without email when the question is skipped', function () {
    $this->artisan('buza:create-admin', ['username' => 'duena', '--name' => 'Dueña BUZA'])
        ->expectsQuestion('Correo (opcional, Enter para omitir)', '')
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'contrasena-segura')
        ->expectsQuestion('Repite la contraseña', 'contrasena-segura')
        ->assertSuccessful();

    expect(User::sole())->email->toBeNull()->role->toBe(Role::Admin);
});

it('creates an admin without email when the option is empty', function () {
    createAdmin(['--email' => '  '])->assertSuccessful();

    expect(User::sole()->email)->toBeNull();
});

it('sends the new admin to the two-factor setup after login when the setting requires it', function () {
    requireAdminTwoFactor();
    createAdmin()->assertSuccessful();

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura']);
    $this->get(gestion('/'))->assertRedirect(gestion('/seguridad/2fa'));
});

// P-44: with the setting off (default) the new admin goes straight in.
it('lets the new admin in without two-factor when the setting does not require it', function () {
    createAdmin()
        ->doesntExpectOutputToContain('deberá configurar la verificación en dos pasos')
        ->assertSuccessful();

    $this->post(gestion('/login'), ['username' => 'duena', 'password' => 'contrasena-segura']);
    $this->get(gestion('/'))->assertOk();
});

it('rejects a short or unconfirmed password', function (string $password, string $confirmation) {
    createAdmin([], $password, $confirmation)
        ->expectsOutputToContain('No se creó el administrador')
        ->assertFailed();

    expect(User::count())->toBe(0);
})->with([
    'short' => ['corta', 'corta'],
    'eleven characters (P-44)' => ['once-caract', 'once-caract'],
    'mismatch' => ['contrasena-segura', 'contrasena-otra'],
]);

it('rejects invalid or taken usernames and emails before asking for the password', function (array $arguments, string $message) {
    User::factory()->create(['username' => 'cajero', 'email' => 'cajero@example.com']);

    $this->artisan('buza:create-admin', array_merge([
        'username' => 'duena', '--name' => 'Dueña', '--email' => 'duena@example.com',
    ], $arguments))
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(User::count())->toBe(1);
})->with([
    'invalid username' => [['username' => 'con espacio'], 'El usuario solo puede tener'],
    'taken username' => [['username' => 'CAJERO'], 'El valor del campo usuario ya está en uso.'],
    'invalid email' => [['--email' => 'no-es-correo'], 'debe ser un correo electrónico válido'],
    'taken email' => [['--email' => 'cajero@example.com'], 'El valor del campo correo ya está en uso.'],
    'missing name' => [['--name' => ' '], 'El campo nombre es obligatorio.'],
]);

it('does not create an admin without interaction', function () {
    expect(Artisan::call('buza:create-admin', [
        'username' => 'duena', '--name' => 'Dueña', '--email' => 'duena@example.com', '--no-interaction' => true,
    ]))->toBe(1);

    expect(User::count())->toBe(0);
});
