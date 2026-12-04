<?php

namespace App\Enums;

/**
 * CAJ-10: cash taken out of the drawer. Both subtract from the expected cash.
 */
enum CashMovementType: string
{
    case Withdrawal = 'withdrawal';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Withdrawal => 'Retiro',
            self::Expense => 'Gasto',
        };
    }
}
