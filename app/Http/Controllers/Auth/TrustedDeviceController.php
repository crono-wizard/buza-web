<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TrustedDevice;
use App\Services\Auth\TrustedDevices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Revokes trusted devices from /seguridad/2fa (P-29). No input besides the
 * route parameter, so there is no FormRequest; authorization is the policy.
 */
class TrustedDeviceController extends Controller
{
    public function __construct(private TrustedDevices $trustedDevices) {}

    public function destroy(Request $request, TrustedDevice $trustedDevice): RedirectResponse
    {
        $isCurrent = $this->trustedDevices->current($request)?->is($trustedDevice) ?? false;

        $trustedDevice->delete();

        return $this->backToSetup('Se revocó el dispositivo.', $isCurrent);
    }

    public function destroyAll(Request $request): RedirectResponse
    {
        $this->trustedDevices->revokeAll($request->user());

        return $this->backToSetup('Se revocaron todos los dispositivos de confianza.', true);
    }

    private function backToSetup(string $status, bool $forgetCookie): RedirectResponse
    {
        $response = redirect()->route('two-factor.setup')->with('status', $status);

        return $forgetCookie ? $response->withCookie($this->trustedDevices->forgetCookie()) : $response;
    }
}
