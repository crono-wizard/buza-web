<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Users\CreateUser;
use App\Actions\Users\SetTemporaryPassword;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * User administration (USR-01, USR-02, USR-06). No destroy: users are deactivated.
 * A new user gets a temporary password, shown once (AUT-08, HU-20).
 */
class UserController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.users.index', [
            'users' => User::with(['branches' => fn ($query) => $query->ordered()])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('gestion.admin.users.create', [
            'user' => new User,
            'branches' => Branch::ordered()->get(),
        ]);
    }

    public function store(UserRequest $request, CreateUser $createUser): RedirectResponse
    {
        $data = $request->userData();
        $password = SetTemporaryPassword::generate();

        $user = $createUser->handle(
            $data,
            $data['role'],
            $password,
            mustChangePassword: true,
            branchIds: $data['branch_ids'],
            canRecordCashMovements: $data['can_record_cash_movements'],
        );

        return redirect()->route('admin.users.edit', $user)
            ->with('status', "Se creó el usuario {$user->username}.")
            ->with('temporary_password', $password);
    }

    public function edit(User $user): View
    {
        return view('gestion.admin.users.edit', [
            'user' => $user->load('branches'),
            'branches' => Branch::ordered()->get(),
        ]);
    }

    public function update(UserRequest $request, User $user, UpdateUser $updateUser): RedirectResponse
    {
        $updateUser->handle($user, $request->userData());

        return redirect()->route('admin.users.edit', $user)->with('status', 'Se guardaron los cambios.');
    }
}
