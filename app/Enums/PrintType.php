<?php

namespace App\Enums;

/**
 * TIC-02..05: what was printed. "cash_copy_skipped" records a copia de caja
 * the cashier skipped after the pause (P-48). "manual_pad" (talonario)
 * arrives with its module.
 */
enum PrintType: string
{
    case Customer = 'customer';
    case CashCopy = 'cash_copy';
    case CashCopySkipped = 'cash_copy_skipped';
    case Reprint = 'reprint';
    case CashReport = 'cash_report';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Ticket cliente',
            self::CashCopy => 'Copia de caja',
            self::CashCopySkipped => 'Copia de caja omitida',
            self::Reprint => 'Reimpresión',
            self::CashReport => 'Corte de caja',
        };
    }

    /** Visible value of ?tipo= in the ticket URL (Spanish URLs). */
    public function slug(): string
    {
        return match ($this) {
            self::Customer => 'cliente',
            self::CashCopy => 'caja',
            self::CashCopySkipped => 'caja-omitida',
            self::Reprint => 'reimpresion',
            self::CashReport => 'corte',
        };
    }

    public static function fromSlug(?string $slug): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        return null;
    }
}
