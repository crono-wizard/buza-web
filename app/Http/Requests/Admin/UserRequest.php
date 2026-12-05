<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * USR-01, USR-02, USR-06: user data from the admin form (create and edit).
 * Staff need at least one branch; admins get none. Access is limited by the
 * route group (role:admin).
 */
class UserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = mb_strtolower(trim((string) $this->input('email')));

        $this->merge([
            'username' => mb_strtolower(trim((string) $this->input('username'))),
            'email' => $email === '' ? null : $email,
            'branch_ids' => array_values(array_filter((array) $this->input('branch_ids', []), 'is_numeric')),
            'can_record_cash_movements' => $this->boolean('can_record_cash_movements'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ignore = $this->editedUser()?->id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'regex:'.User::USERNAME_PATTERN, Rule::unique('users', 'username')->ignore($ignore)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($ignore)],
            'role' => ['required', Rule::enum(Role::class)],
            'branch_ids' => ['array', Rule::requiredIf(fn () => $this->input('role') === Role::Staff->value)],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            'can_record_cash_movements' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_ids.required' => 'Asigna al menos una sucursal al staff.',
        ];
    }

    /**
     * An admin cannot remove their own admin role (they would lock themselves out).
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->editedUser()?->is($this->user()) && $this->input('role') !== Role::Admin->value) {
                    $validator->errors()->add('role', 'No puedes quitarte el rol de administrador.');
                }

                // P-45: legacy.* is reserved for the users of the legacy import (kept when editing one).
                $username = (string) $this->input('username');
                if (User::isLegacyUsername($username) && $this->editedUser()?->username !== $username) {
                    $validator->errors()->add('username', 'Los usuarios que empiezan con "legacy." están reservados para el historial del sistema anterior.');
                }
            },
        ];
    }

    /**
     * @return array{name: string, username: string, email: ?string, role: Role, branch_ids: list<int>, can_record_cash_movements: bool}
     */
    public function userData(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'role' => Role::from($data['role']),
            'branch_ids' => array_map('intval', $data['branch_ids'] ?? []),
            'can_record_cash_movements' => (bool) $data['can_record_cash_movements'],
        ];
    }

    private function editedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
