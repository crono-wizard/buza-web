<?php

use App\Actions\Users\DeactivateUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * AUT-09: an inactive user cannot log in and loses every open session.
 */

function insertSession(string $id, ?int $userId): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $userId,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);
}

it('deactivates the user and deletes only their session rows', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    insertSession('a', $user->id);
    insertSession('b', $user->id);
    insertSession('c', $other->id);
    insertSession('d', null);

    app(DeactivateUser::class)->handle($user);

    expect($user->fresh()->is_active)->toBeFalse()
        ->and(DB::table('sessions')->pluck('id')->sort()->values()->all())->toBe(['c', 'd']);
});

it('rotates the remember token', function () {
    $user = User::factory()->create();
    $token = $user->remember_token;

    app(DeactivateUser::class)->handle($user);

    expect($user->fresh()->remember_token)->not->toBe($token);
});

it('logs out a deactivated user on the next request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(gestion('/'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get(gestion('/'))
        ->assertRedirect(gestion('/login'))
        ->assertSessionHas('status');
    $this->assertGuest();
});

it('invalidates a database-stored session of a deactivated user', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['username' => 'cajero', 'password' => 'contrasena-segura']);

    $this->post(gestion('/login'), ['username' => 'cajero', 'password' => 'contrasena-segura']);
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);

    app(DeactivateUser::class)->handle($user);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

it('does not let a deactivated user log in again', function () {
    $user = User::factory()->create(['username' => 'cajero', 'password' => 'contrasena-segura']);
    app(DeactivateUser::class)->handle($user);

    $this->post(gestion('/login'), ['username' => 'cajero', 'password' => 'contrasena-segura'])
        ->assertSessionHasErrors(['username' => 'Usuario o contraseña incorrectos.']);
    $this->assertGuest();
});
