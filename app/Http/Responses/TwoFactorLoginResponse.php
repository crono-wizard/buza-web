<?php

namespace App\Http\Responses;

use App\Services\Auth\TrustedDevices;
use Laravel\Fortify\Http\Responses\TwoFactorLoginResponse as FortifyTwoFactorLoginResponse;

/**
 * Response after a valid two-factor code: Fortify's redirect plus, when the
 * user ticked "Confiar en este dispositivo 30 días", the trusted device cookie (P-29).
 */
class TwoFactorLoginResponse extends FortifyTwoFactorLoginResponse
{
    public function __construct(private TrustedDevices $trustedDevices) {}

    public function toResponse($request)
    {
        $response = parent::toResponse($request);

        if ($request->boolean('remember_device') && $request->user() !== null) {
            $response->headers->setCookie($this->trustedDevices->trust($request->user(), $request));
        }

        return $response;
    }
}
