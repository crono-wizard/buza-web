<?php

namespace App\Enums;

/**
 * A print request from a device: the original after charging (ticket cliente
 * + copia de caja, TIC-02), a reprint (TIC-03) or a corte (TIC-05).
 */
enum PrintJobType: string
{
    case Original = 'original';
    case Reprint = 'reprint';
    case CashReport = 'cash_report';

    /**
     * @return list<PrintType>
     */
    public function types(): array
    {
        return match ($this) {
            self::Original => [PrintType::Customer, PrintType::CashCopy],
            self::Reprint => [PrintType::Reprint],
            self::CashReport => [PrintType::CashReport],
        };
    }
}
