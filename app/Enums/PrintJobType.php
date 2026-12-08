<?php

namespace App\Enums;

/**
 * A print request from a device: the original after charging (ticket cliente
 * + copia de caja, TIC-02), only the ticket cliente when the device pauses
 * before the copy (P-48), a reprint (TIC-03) or a corte (TIC-05).
 */
enum PrintJobType: string
{
    case Original = 'original';
    case Customer = 'customer';
    case Reprint = 'reprint';
    case CashReport = 'cash_report';

    /**
     * Documents sent and recorded now.
     *
     * @return list<PrintType>
     */
    public function types(): array
    {
        return match ($this) {
            self::Original => [PrintType::Customer, PrintType::CashCopy],
            self::Customer => [PrintType::Customer],
            self::Reprint => [PrintType::Reprint],
            self::CashReport => [PrintType::CashReport],
        };
    }

    /**
     * Documents sent now but printed and recorded later, when the cashier
     * asks (P-48): the copia de caja after the pause.
     *
     * @return list<PrintType>
     */
    public function deferredTypes(): array
    {
        return $this === self::Customer ? [PrintType::CashCopy] : [];
    }
}
