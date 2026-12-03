<?php

namespace App\Enums;

/** AUT-05: admins work in Administración (no branch) or Venta (with a branch); staff only in Venta. */
enum AppMode: string
{
    case Admin = 'admin';
    case Sale = 'sale';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administración',
            self::Sale => 'Venta',
        };
    }
}
