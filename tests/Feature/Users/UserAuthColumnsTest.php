<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function insertUser(array $overrides = []): void
{
    DB::table('users')->insert(array_merge([
        'name' => 'Prueba',
        'username' => 'prueba',
        'email' => null,
        'password' => 'hash',
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides));
}

it('defaults new rows to an active staff user that must change its password', function () {
    insertUser();

    $user = User::where('username', 'prueba')->firstOrFail();

    expect($user->role)->toBe(Role::Staff)
        ->and($user->is_active)->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->last_login_at)->toBeNull();
});

it('rejects an unknown role', function () {
    insertUser(['role' => 'owner']);
})->throws(QueryException::class);

it('rejects an admin without email', function () {
    insertUser(['role' => 'admin', 'email' => null]);
})->throws(QueryException::class);

it('accepts an admin with email and a staff user without email', function () {
    insertUser(['role' => 'admin', 'username' => 'jefe', 'email' => 'jefe@example.com']);
    insertUser(['role' => 'staff', 'username' => 'cajero', 'email' => null]);

    expect(User::count())->toBe(2);
});

it('rejects removing the email of an existing admin', function () {
    $admin = User::factory()->admin()->create();

    DB::table('users')->where('id', $admin->id)->update(['email' => null]);
})->throws(QueryException::class);

it('does not mass assign security columns', function () {
    $user = User::factory()->create();

    $user->fill([
        'role' => 'admin',
        'is_active' => false,
        'must_change_password' => true,
    ])->save();

    expect($user->fresh())
        ->role->toBe(Role::Staff)
        ->is_active->toBeTrue()
        ->must_change_password->toBeFalse();
});

it('scopes active users', function () {
    User::factory()->create();
    User::factory()->inactive()->create();

    expect(User::active()->count())->toBe(1);
});

it('identifies admins and confirmed two-factor', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $staff = User::factory()->create();

    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->hasConfirmedTwoFactor())->toBeTrue()
        ->and($staff->isAdmin())->toBeFalse()
        ->and($staff->hasConfirmedTwoFactor())->toBeFalse();
});
