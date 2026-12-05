<?php

namespace App\Data;

use App\Enums\ToppingMode;
use App\Services\Pricing\Money;
use InvalidArgumentException;

/**
 * Effective price of one ice cream in a branch (PRE-01..03, arquitectura §7.2):
 * price of the size × mode, included toppings, extra price per category and
 * subtotal = unit price + Σ extras × extra price. Pure: no database.
 */
final readonly class PriceQuote
{
    /**
     * @param  array<string, Money>  $extraPrices  effective extra price per category code allowed by the mode
     * @param  array<string, int>  $extras  extras charged per category code
     */
    private function __construct(
        public ToppingMode $mode,
        public Money $unitPrice,
        public int $includedToppings,
        public array $extraPrices,
        public array $extras,
        public Money $extrasTotal,
        public Money $subtotal,
    ) {}

    /**
     * @param  array<string, Money>  $extraPrices  effective extra price per category code (any categories)
     * @param  array<string, int>  $extras  extras per category code; zero counts are ignored
     *
     * @throws InvalidArgumentException extras of a category the mode does not allow, or negative counts
     */
    public static function calculate(
        ToppingMode $mode,
        Money $unitPrice,
        int $includedToppings,
        array $extraPrices,
        array $extras = [],
    ): self {
        $allowed = $mode->extraCategoryCodes();
        $charged = [];
        $extrasTotal = Money::zero();

        foreach ($extras as $code => $count) {
            if (! is_int($count) || $count < 0) {
                throw new InvalidArgumentException("Cantidad de extras no válida para {$code}.");
            }

            if ($count === 0) {
                continue;
            }

            if (! in_array($code, $allowed, true)) {
                throw new InvalidArgumentException("La modalidad {$mode->label()} no admite extras de {$code}.");
            }

            if (! isset($extraPrices[$code])) {
                throw new InvalidArgumentException("No hay precio de extra para {$code}.");
            }

            $charged[$code] = $count;
            $extrasTotal = $extrasTotal->plus($extraPrices[$code]->times($count));
        }

        return new self(
            mode: $mode,
            unitPrice: $unitPrice,
            includedToppings: $mode->allowsToppings() ? $includedToppings : 0,
            extraPrices: array_intersect_key($extraPrices, array_flip($allowed)),
            extras: $charged,
            extrasTotal: $extrasTotal,
            subtotal: $unitPrice->plus($extrasTotal),
        );
    }
}
