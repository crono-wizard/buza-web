<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->create([
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ]);
});

it('logs in with username and password on the management domain', function () {
    $this->post(gestion('/login'), [
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ])->assertRedirect('/');

    $this->assertAuthenticatedAs($this->user);
});

it('normalizes the username to lowercase', function () {
    $this->post(gestion('/login'), [
        'username' => '  CaJeRo ',
        'password' => 'contrasena-segura',
    ]);

    $this->assertAuthenticatedAs($this->user);
});

it('does not log in by email', function () {
    $this->post(gestion('/login'), [
        'email' => $this->user->email,
        'password' => 'contrasena-segura',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

it('rejects a wrong password', function () {
    $this->post(gestion('/login'), [
        'username' => 'cajero',
        'password' => 'incorrecta',
    ])->assertSessionHasErrors('username');

    $this->assertGuest();
});

it('throttles after five failed attempts per minute', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post(gestion('/login'), ['username' => 'cajero', 'password' => 'incorrecta']);
    }

    $this->post(gestion('/login'), ['username' => 'cajero', 'password' => 'contrasena-segura'])
        ->assertSessionHasErrors(['username' => 'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.']);

    $this->assertGuest();
});

it('has no public registration', function () {
    $this->post(gestion('/register'), [
        'name' => 'Nuevo',
        'username' => 'nuevo',
        'password' => 'contrasena-segura',
        'password_confirmation' => 'contrasena-segura',
    ])->assertNotFound();

    $this->get(gestion('/register'))->assertNotFound();
});

it('renders the login page in Spanish without a remember me option', function () {
    $this->get(gestion('/login'))
        ->assertOk()
        ->assertSee('Iniciar sesión')
        ->assertSee('name="username"', false)
        ->assertSee('name="password"', false)
        ->assertSee('autocapitalize="none"', false)
        ->assertDontSee('name="remember"', false)
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('rejects an inactive user with the same generic message as a wrong password', function () {
    $this->user->forceFill(['is_active' => false])->save();

    $this->post(gestion('/login'), [
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ])->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);

    $this->assertGuest();
    expect(LoginLog::sole()->event)->toBe(LoginEvent::Failed);
});

it('shows the generic message for a wrong password', function () {
    $this->post(gestion('/login'), [
        'username' => 'cajero',
        'password' => 'incorrecta',
    ])->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);
});

it('ignores a remember me request', function () {
    $response = $this->post(gestion('/login'), [
        'username' => 'cajero',
        'password' => 'contrasena-segura',
        'remember' => 'on',
    ]);

    $this->assertAuthenticatedAs($this->user);
    expect($response->getCookie(Auth::guard()->getRecallerName(), decrypt: false))->toBeNull()
        ->and($this->user->fresh()->remember_token)->toBe($this->user->remember_token);
});

it('redirects a guest from the home page to the login page', function () {
    $this->get(gestion('/'))->assertRedirect(gestion('/login'));
});

it('redirects an authenticated user away from the login page', function () {
    $this->actingAs($this->user)->get(gestion('/login'))->assertRedirect('/');
});

it('shows name, role and logout on the provisional home page', function () {
    $this->user->forceFill(['name' => 'Ana López'])->save();

    $this->actingAs($this->user)
        ->get(gestion('/'))
        ->assertOk()
        ->assertSee('Ana López')
        ->assertSee('Staff')
        ->assertSee('Cerrar sesión')
        ->assertSee('action="'.gestion('/logout').'"', false);
});

it('shows the admin role label on the home page', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->get(gestion('/'))
        ->assertSee('Administrador');
});

it('does not expose Fortify routes on the public site', function () {
    $this->post('http://'.config('buza.domains.site').'/login', [
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ])->assertNotFound();

    $this->assertGuest();
});

it('logs out and goes back to the login page', function () {
    $this->actingAs($this->user)
        ->post(gestion('/logout'))
        ->assertRedirect('/login');

    $this->assertGuest();
});
