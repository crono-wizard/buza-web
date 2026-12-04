<?php

namespace App\Actions\Users;

use App\Enums\ActivityAction;
use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Users\AdminGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * USR-01, USR-02, USR-06: edits a user. Demoting an admin never leaves the
 * system without active admins (USR-03). Branches and the cash movements
 * permission only apply to staff. A staff user that loses its active branch
 * is sent back to choose (or rejected) on its next request.
 */
class UpdateUser
{
    private const LOGGED = ['name', 'username', 'email', 'role', 'can_record_cash_movements'];

    public function __construct(
        private AdminGuard $adminGuard,
        private ActivityLogger $activity,
    ) {}

    /**
     * @param  array{name: string, username: string, email: ?string, role: Role, branch_ids: list<int>, can_record_cash_movements: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            if ($user->isAdmin() && $data['role'] !== Role::Admin) {
                $this->adminGuard->ensureAnotherActiveAdmin($user);
            }

            $isStaff = $data['role'] === Role::Staff;
            $before = [...$this->activity->snapshot($user, self::LOGGED), 'branches' => $this->branchNames($user)];

            $user->fill([
                'name' => trim($data['name']),
                'username' => mb_strtolower(trim($data['username'])),
                'email' => $data['email'] === null ? null : mb_strtolower(trim($data['email'])),
            ])->forceFill([
                'role' => $data['role'],
                'can_record_cash_movements' => $isStaff && $data['can_record_cash_movements'],
            ])->save();

            $user->branches()->sync($isStaff ? $data['branch_ids'] : []);

            $after = [...$this->activity->snapshot($user, self::LOGGED), 'branches' => $this->branchNames($user)];
            $changes = $this->activity->diff($before, $after);

            if ($changes !== []) {
                $this->activity->log(ActivityAction::UserUpdated, $user, $changes);
            }

            return $user;
        });
    }

    /**
     * @return list<string>
     */
    private function branchNames(User $user): array
    {
        return $user->branches()->orderBy('name')->pluck('name')->all();
    }
}
