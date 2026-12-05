<?php

namespace App\Data;

use App\Enums\SaleLineKind;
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

    public function kind(): SaleLineKind
    {
        return $this->quote instanceof PriceQuote ? SaleLineKind::IceCream : $this->quote->kind;
    }

    /** An ice cream (counted in "Helados"), not a fixed-price product nor a standalone topping. */
    public function isIceCream(): bool
    {
        return $this->kind() === SaleLineKind::IceCream;
    }

    public function total(): Money
    {
        return $this->subtotal->minus($this->discount);
    }
}
