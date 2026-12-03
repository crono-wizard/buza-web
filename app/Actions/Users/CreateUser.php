<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;

/**
 * Creates a user with an explicit role and password state. Input is validated
 * by the caller (buza:create-admin now; the users module's FormRequest later).
 */
class CreateUser
{
    /**
     * @param  array{name: string, username: string, email: ?string}  $attributes
     */
    public function handle(array $attributes, Role $role, string $password, bool $mustChangePassword): User
    {
        $user = new User([
            'name' => trim($attributes['name']),
            'username' => mb_strtolower(trim($attributes['username'])),
            'email' => $attributes['email'] === null ? null : mb_strtolower(trim($attributes['email'])),
            'password' => $password,
        ]);

        $user->forceFill([
            'role' => $role,
            'is_active' => true,
            'must_change_password' => $mustChangePassword,
        ])->save();

        return $user;
    }
}
