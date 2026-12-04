<?php

namespace App\Data;

use App\Services\Pricing\Money;

/**
 * A priced line of an order with its share of the discount.
 */
final readonly class CalculatedLine
{
    public function __construct(
        public PriceQuote $quote,
        public int $quantity,
        public Money $subtotal,
        public Money $discount,
    ) {}

    public function total(): Money
    {
        return $this->subtotal->minus($this->discount);
    }
}
