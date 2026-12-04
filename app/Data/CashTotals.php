<?php

namespace App\Data;

use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Services\Pricing\Money;

/**
 * Totals of a cash session (CAJ-04, CAJ-05): the live corte, the original
 * closing or an adjustment. Same shape everywhere so they can be compared.
 */
final readonly class CashTotals
{
    /** Money totals compared between the original closing and an adjustment (CAJ-11). */
    public const MONEY = [
        'gross_total' => 'Total bruto',
        'discount_total' => 'Descuentos',
        'net_total' => 'Total neto',
        'extras_total' => 'Extras',
        'cash_total' => 'Efectivo vendido',
        'card_total' => 'Tarjeta',
        'withdrawals_total' => 'Retiros',
        'expenses_total' => 'Gastos',
        'expected_cash' => 'Efectivo esperado',
    ];

    public const COUNTS = [
        'sales_count' => 'Ventas',
        'items_count' => 'Helados',
        'voided_count' => 'Anuladas',
        'manual_sales_count' => 'Ventas manuales',
    ];

    /**
     * @param  array<string, int>  $counts  by COUNTS key
     * @param  array<string, Money>  $money  by MONEY key
     * @param  array<string, mixed>  $summary  frozen breakdown (CashSessionSummaryBuilder)
     */
    public function __construct(
        public array $counts,
        public array $money,
        public ?Money $countedCash,
        public ?Money $cashDifference,
        public array $summary,
    ) {}

    public static function fromRecord(CashSession|CashSessionAdjustment $record): self
    {
        return new self(
            counts: collect(self::COUNTS)->mapWithKeys(fn ($label, $key) => [$key => (int) $record->{$key}])->all(),
            money: collect(self::MONEY)->mapWithKeys(fn ($label, $key) => [$key => Money::of($record->{$key} ?? '0')])->all(),
            countedCash: $record->counted_cash === null ? null : Money::of($record->counted_cash),
            cashDifference: $record->cash_difference === null ? null : Money::of($record->cash_difference),
            summary: $record->summary ?? [],
        );
    }

    public function count(string $key): int
    {
        return $this->counts[$key];
    }

    public function money(string $key): Money
    {
        return $this->money[$key];
    }

    /** Ticket promedio: net total / sales. */
    public function averageTicket(): Money
    {
        $sales = $this->counts['sales_count'];

        return $sales === 0 ? Money::zero() : $this->money['net_total']->dividedBy($sales);
    }

    /**
     * Columns for cash_sessions / cash_session_adjustments.
     *
     * @return array<string, mixed>
     */
    public function toColumns(): array
    {
        return [
            ...$this->counts,
            ...array_map(fn (Money $money) => $money->toDecimal(), $this->money),
            'cash_difference' => $this->cashDifference?->toDecimal(),
            'summary' => $this->summary,
        ];
    }
}
