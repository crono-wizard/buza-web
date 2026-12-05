<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TrustedDevices;
use App\Services\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Fortify;

/**
 * Security screen for two-factor authentication (AUT-03): enable, confirm with
 * a TOTP code, regenerate recovery codes, revoke trusted devices (P-29) and
 * disable (staff always; admins only when the setting does not require it, P-44).
 */
class TwoFactorSetupController extends Controller
{
    /** Statuses after which the recovery codes are shown once. */
    private const SHOW_CODES_AFTER = [
        Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED,
        Fortify::RECOVERY_CODES_GENERATED,
    ];

    public function __invoke(Request $request, TrustedDevices $trustedDevices, Settings $settings): View
    {
        $user = $request->user();

        $state = match (true) {
            $user->hasConfirmedTwoFactor() => 'active',
            $user->two_factor_secret !== null => 'pending',
            default => 'inactive',
        };

        return view('auth.two-factor-setup', [
            'user' => $user,
            'state' => $state,
            'qrCode' => $state === 'pending'
                ? 'data:image/svg+xml;base64,'.base64_encode($user->twoFactorQrCodeSvg())
                : null,
            'secretKey' => $state === 'pending'
                ? trim(chunk_split(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), 4, ' '))
                : null,
            'recoveryCodes' => $state === 'active' && in_array(session('status'), self::SHOW_CODES_AFTER, true)
                ? $user->recoveryCodes()
                : [],
            'canDisable' => $user->can('disable-own-two-factor'),
            // P-44: the admin must set it up before continuing.
            'mandatory' => $user->isAdmin() && $settings->requireAdminTwoFactor(),
            // P-29: valid trusted devices, this browser's one marked in the list.
            'trustedDevices' => $state === 'active'
                ? $user->trustedDevices()->valid()->latest('last_used_at')->latest('id')->get()
                : collect(),
            'currentDeviceId' => $trustedDevices->current($request)?->id,
        ]);
    }
}
