<?php

namespace App\Data;

use App\Services\Pricing\Money;
use InvalidArgumentException;

/**
 * Effective price of a fixed-price product line (PRE-07, PRE-08, P-42):
 * subtotal = unit price × quantity, without toppings or extras. Pure.
 */
final readonly class FixedQuote
{
    public Money $extrasTotal;

    public Money $subtotal;

    public function __construct(
        public Money $unitPrice,
        public int $quantity,
    ) {
        if ($quantity < 1) {
            throw new InvalidArgumentException('La cantidad debe ser al menos 1.');
        }

        $this->extrasTotal = Money::zero();
        $this->subtotal = $unitPrice->times($quantity);
    }
}
