<?php

namespace App\Data;

use App\Enums\DiscountType;
use App\Services\Pricing\DiscountCalculator;
use App\Services\Pricing\Money;

/**
 * Totals of an order (arquitectura §7.2): line subtotal = unit price × quantity
 * + extras; discount computed on the order subtotal and prorated. Pure.
 */
final readonly class CalculatedOrder
{
    /**
     * @param  list<CalculatedLine>  $lines
     */
    private function __construct(
        public array $lines,
        public Money $subtotal,
        public Money $extrasTotal,
        public DiscountType $discountType,
        public Money $discountValue,
        public Money $discount,
        public Money $total,
    ) {}

    /**
     * @param  list<PriceQuote>  $quotes  one per line (quantity 1, like the legacy POS)
     *
     * @throws \InvalidArgumentException invalid discount
     */
    public static function calculate(array $quotes, DiscountType $discountType = DiscountType::None, ?Money $discountValue = null): self
    {
        $discountValue = $discountType === DiscountType::None ? Money::zero() : ($discountValue ?? Money::zero());
        $subtotals = array_map(fn (PriceQuote $quote) => $quote->subtotal, $quotes);
        $subtotal = array_reduce($subtotals, fn (Money $sum, Money $line) => $sum->plus($line), Money::zero());
        $extras = array_reduce($quotes, fn (Money $sum, PriceQuote $quote) => $sum->plus($quote->extrasTotal), Money::zero());

        $discount = DiscountCalculator::total($discountType, $discountValue, $subtotal);
        $shares = DiscountCalculator::allocate($discount, $subtotals);

        $lines = array_map(
            fn (PriceQuote $quote, Money $share) => new CalculatedLine($quote, 1, $quote->subtotal, $share),
            $quotes,
            $shares,
        );

        return new self($lines, $subtotal, $extras, $discountType, $discountValue, $discount, $subtotal->minus($discount));
    }

    public function itemsCount(): int
    {
        return array_sum(array_map(fn (CalculatedLine $line) => $line->quantity, $this->lines));
    }
}
