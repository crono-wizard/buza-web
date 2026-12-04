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

    /** Failed attempts, highlighted in the access log. */
    public function isFailure(): bool
    {
        return in_array($this, [self::Failed, self::Locked, self::TwoFactorFailed], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Inicio de sesión',
            self::Failed => 'Intento fallido',
            self::Locked => 'Bloqueado por intentos',
            self::TwoFactorFailed => 'Código de dos pasos incorrecto',
            self::TwoFactorReset => 'Verificación en dos pasos quitada',
            self::TrustedDeviceUsed => 'Dispositivo de confianza',
            self::Logout => 'Cierre de sesión',
            self::PasswordReset => 'Contraseña restablecida',
        };
    }
}
