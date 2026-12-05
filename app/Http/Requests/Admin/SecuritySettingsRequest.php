<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * AUT-03, P-44: require two-factor from admins (checkbox; its hidden input sends 0).
 */
class SecuritySettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['require_admin_two_factor' => ['required', 'boolean']];
    }

    public function requireAdminTwoFactor(): bool
    {
        return $this->boolean('require_admin_two_factor');
    }
}
