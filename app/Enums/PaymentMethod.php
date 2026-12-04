<?php

namespace App\Enums;

/**
 * POS-06. "Pago mixto" = cash + card (CLAUDE.md vocabulary).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::Card => 'Tarjeta',
            self::Mixed => 'Pago mixto',
        };
    }
}
