<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Fortify;

/**
 * Security screen for two-factor authentication (AUT-03): enable, confirm with
 * a TOTP code, regenerate recovery codes and, for staff only, disable.
 */
class TwoFactorSetupController extends Controller
{
    /** Statuses after which the recovery codes are shown once. */
    private const SHOW_CODES_AFTER = [
        Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED,
        Fortify::RECOVERY_CODES_GENERATED,
    ];

    public function __invoke(Request $request): View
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
        ]);
    }
}
