<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

function gestion(string $path): string
{
    return 'http://'.config('buza.domains.gestion').$path;
}

beforeEach(function () {
    RateLimiter::clear('login');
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
        ->assertStatus(429);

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

it('does not render Fortify views yet', function () {
    $this->get(gestion('/login'))->assertStatus(405);
});

it('does not expose Fortify routes on the public site', function () {
    $this->post('http://'.config('buza.domains.site').'/login', [
        'username' => 'cajero',
        'password' => 'contrasena-segura',
    ])->assertNotFound();

    $this->assertGuest();
});

it('logs out', function () {
    $this->actingAs($this->user)
        ->post(gestion('/logout'))
        ->assertRedirect();

    $this->assertGuest();
});
