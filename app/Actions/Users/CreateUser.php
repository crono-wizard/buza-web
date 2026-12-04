<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Creates a user with an explicit role and password state (buza:create-admin,
 * and the users module with a temporary password, AUT-08). Input is validated
 * by the caller. Branches and the cash movements permission only apply to staff
 * (USR-02, USR-06): admins get none.
 */
class CreateUser
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array{name: string, username: string, email: ?string}  $attributes
     * @param  list<int>  $branchIds
     */
    public function handle(
        array $attributes,
        Role $role,
        string $password,
        bool $mustChangePassword,
        array $branchIds = [],
        bool $canRecordCashMovements = false,
    ): User {
        return DB::transaction(function () use ($attributes, $role, $password, $mustChangePassword, $branchIds, $canRecordCashMovements) {
            $user = new User([
                'name' => trim($attributes['name']),
                'username' => mb_strtolower(trim($attributes['username'])),
                'email' => $attributes['email'] === null ? null : mb_strtolower(trim($attributes['email'])),
                'password' => $password,
            ]);

            $isStaff = $role === Role::Staff;

            $user->forceFill([
                'role' => $role,
                'is_active' => true,
                'must_change_password' => $mustChangePassword,
                'can_record_cash_movements' => $isStaff && $canRecordCashMovements,
            ])->save();

            $user->branches()->sync($isStaff ? $branchIds : []);

            $this->activity->log(ActivityAction::UserCreated, $user, [
                ...$this->activity->snapshot($user, ['name', 'username', 'email', 'role', 'can_record_cash_movements']),
                'branches' => $user->branches()->orderBy('name')->pluck('name')->all(),
            ]);

            return $user;
        });
    }
}
