<?php

namespace App\Data;

use App\Services\Pricing\Money;

/**
 * A priced line of an order with its share of the discount.
 */
final readonly class CalculatedLine
{
    public function __construct(
        public PriceQuote|FixedQuote $quote,
        public int $quantity,
        public Money $subtotal,
        public Money $discount,
    ) {}

    /** An ice cream (counted in "Helados"), not a fixed-price product. */
    public function isIceCream(): bool
    {
        return $this->quote instanceof PriceQuote;
    }

    public function total(): Money
    {
        return $this->subtotal->minus($this->discount);
    }
}
