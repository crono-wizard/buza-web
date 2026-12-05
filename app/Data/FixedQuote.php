<?php

namespace App\Data;

use App\Enums\SaleLineKind;
use App\Services\Pricing\Money;
use InvalidArgumentException;

/**
 * Effective price of a line sold by quantity: a fixed-price product (PRE-07,
 * PRE-08, P-42) or a standalone topping at its extra price (P-47).
 * subtotal = unit price × quantity, without toppings or extras. Pure.
 */
final readonly class FixedQuote
{
    public Money $extrasTotal;

    public Money $subtotal;

    public function __construct(
        public Money $unitPrice,
        public int $quantity,
        public SaleLineKind $kind = SaleLineKind::Fixed,
    ) {
        if (! $kind->byQuantity()) {
            throw new InvalidArgumentException('Un helado no se cotiza por cantidad.');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('La cantidad debe ser al menos 1.');
        }

        $this->extrasTotal = Money::zero();
        $this->subtotal = $unitPrice->times($quantity);
    }
}
