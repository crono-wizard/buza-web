<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Settings\UpdateSecuritySettings;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SecuritySettingsRequest;
use App\Models\User;
use App\Services\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * AUT-03, P-44: two-factor for admins, required or optional.
 */
class SecuritySettingsController extends Controller
{
    public function edit(Settings $settings): View
    {
        return view('gestion.admin.settings.security', [
            'requireAdminTwoFactor' => $settings->requireAdminTwoFactor(),
            'adminsWithoutTwoFactor' => User::where('role', Role::Admin)->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'))
                ->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(SecuritySettingsRequest $request, UpdateSecuritySettings $updateSecuritySettings): RedirectResponse
    {
        $updateSecuritySettings->handle($request->requireAdminTwoFactor());

        return redirect()->route('admin.settings.security.edit')->with('status', 'Ajustes de seguridad guardados.');
    }
}
