<?php

namespace App\Enums;

/**
 * Rows of cash_session_adjustments (CAJ-03, CAJ-11).
 */
enum AdjustmentReason: string
{
    case ManualSale = 'manual_sale';
    case VoidAfterClose = 'void_after_close';
    case Reopened = 'reopened';

    public function label(): string
    {
        return match ($this) {
            self::ManualSale => 'Venta manual capturada',
            self::VoidAfterClose => 'Anulación después del cierre',
            self::Reopened => 'Cierre reemplazado por reapertura',
        };
    }
}
