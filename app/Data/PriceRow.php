<?php

namespace App\Data;

use App\Services\Pricing\Money;

/**
 * One price of a branch for the PRE-04 screen: base, override (if any) and the
 * effective price the POS charges. A fixed-price product may have no base
 * (P-42): without override it has no effective price and is not sold.
 */
final readonly class PriceRow
{
    public function __construct(
        public int $id,
        public string $label,
        public ?Money $base,
        public ?Money $override,
        public ?int $includedToppings = null,
    ) {}

    public function effective(): ?Money
    {
        return $this->override ?? $this->base;
    }

    /** The branch charges something other than the base price. */
    public function differs(): bool
    {
        return $this->override !== null && ($this->base === null || ! $this->override->equals($this->base));
    }
}
