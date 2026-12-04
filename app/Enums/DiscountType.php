<?php

namespace App\Enums;

/**
 * POS-05: one discount per sale, by percentage or by amount.
 */
enum DiscountType: string
{
    case None = 'none';
    case Percent = 'percent';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sin descuento',
            self::Percent => 'Porcentaje',
            self::Amount => 'Monto',
        };
    }
}
