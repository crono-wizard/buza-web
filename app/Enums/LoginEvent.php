<?php

namespace App\Enums;

enum LoginEvent: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Locked = 'locked';
    case TwoFactorFailed = 'two_factor_failed';
    case TwoFactorReset = 'two_factor_reset';
    case TrustedDeviceUsed = 'trusted_device_used';
    case Logout = 'logout';
    case PasswordReset = 'password_reset';
}
