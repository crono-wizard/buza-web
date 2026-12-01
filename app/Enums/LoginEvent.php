<?php

namespace App\Enums;

enum LoginEvent: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Locked = 'locked';
    case TwoFactorFailed = 'two_factor_failed';
    case Logout = 'logout';
    case PasswordReset = 'password_reset';
}
