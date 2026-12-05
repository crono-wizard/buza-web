<?php

namespace App\Actions\Fortify;

use App\Enums\Role;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Rule|array<mixed>|string>
     */
    protected function passwordRules(Role $role): array
    {
        // AUT-07, P-44: minimum 12 characters for admins, 10 for staff.
        return ['required', 'string', Password::min($role->minPasswordLength()), 'confirmed'];
    }
}
