<?php

use App\Enums\LoginEvent;
use App\Models\LoginLog;
use App\Models\User;

/*
 * AUT-06: idle timeout per role (staff 120 min, admin 30 min, configurable).
 */

// The middleware compares now() in seconds: with the real clock, a second
// ticking between the first request and travel() turns "30 minutes" into
// 1801 s and the session expires at the limit. Every test starts frozen.
beforeEach(fn () => $this->freezeTime());

function visitHome()
{
    return test()->get(gestion('/'));
}

function assertExpired($response): void
{
    $response->assertRedirect(gestion('/login'))
        ->assertSessionHas('status', 'Tu sesión se cerró por inactividad. Vuelve a iniciar sesión.');
    test()->assertGuest();
}

it('keeps a staff session active up to 120 idle minutes', function () {
    $this->actingAs(User::factory()->create());
    visitHome()->assertOk();

    $this->travel(120)->minutes();

    visitHome()->assertOk();
});

it('closes a staff session after 120 idle minutes', function () {
    $this->actingAs(User::factory()->create());
    visitHome()->assertOk();

    $this->travel(121)->minutes();

    assertExpired(visitHome());
});

it('closes an admin session after 30 idle minutes', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());
    visitHome()->assertOk();

    $this->travel(30)->minutes();
    visitHome()->assertOk();

    $this->travel(31)->minutes();
    assertExpired(visitHome());
});

it('counts every request as activity', function () {
    $this->actingAs(User::factory()->create());
    visitHome()->assertOk();

    foreach (range(1, 3) as $step) {
        $this->travel(100)->minutes();
        visitHome()->assertOk();
    }
});

it('uses the configured timeout', function () {
    config(['buza.idle_timeout.staff' => 10]);
    $this->actingAs(User::factory()->create());
    visitHome()->assertOk();

    $this->travel(11)->minutes();

    assertExpired(visitHome());
});

it('records the expiration as a logout', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    visitHome();

    $this->travel(121)->minutes();
    visitHome();

    expect(LoginLog::sole())
        ->event->toBe(LoginEvent::Logout)
        ->user_id->toBe($user->id);
});

it('expires the session on Fortify routes too', function () {
    $this->actingAs(User::factory()->create(['password' => 'temporal-123']));
    visitHome();

    $this->travel(121)->minutes();

    $this->put(gestion('/user/password'), [
        'current_password' => 'temporal-123',
        'password' => 'nueva-contrasena',
        'password_confirmation' => 'nueva-contrasena',
    ])->assertRedirect(gestion('/login'));
    test()->assertGuest();
});
