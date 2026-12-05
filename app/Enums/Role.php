<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Staff => 'Staff',
        };
    }

    /** AUT-07, P-44: minimum length of a new password. */
    public function minPasswordLength(): int
    {
        return match ($this) {
            self::Admin => 12,
            self::Staff => 10,
        };
    }
}
