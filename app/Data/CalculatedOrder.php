<?php

namespace App\Data;

use App\Enums\DiscountType;
use App\Enums\SaleLineKind;
use App\Services\Pricing\DiscountCalculator;
use App\Services\Pricing\Money;

/**
 * Totals of an order (arquitectura §7.2): line subtotal = unit price × quantity
 * + extras; discount computed on the order subtotal and prorated over every
 * line, ice creams, fixed-price products (P-42) and standalone toppings (P-47)
 * alike. Pure.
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
     * @param  list<PriceQuote|FixedQuote>  $quotes  one per line: an ice cream (quantity 1, like the legacy POS), or a fixed-price product or standalone topping with its quantity
     *
     * @throws \InvalidArgumentException invalid discount
     */
    public static function calculate(array $quotes, DiscountType $discountType = DiscountType::None, ?Money $discountValue = null): self
    {
        $discountValue = $discountType === DiscountType::None ? Money::zero() : ($discountValue ?? Money::zero());
        $subtotals = array_map(fn (PriceQuote|FixedQuote $quote) => $quote->subtotal, $quotes);
        $subtotal = array_reduce($subtotals, fn (Money $sum, Money $line) => $sum->plus($line), Money::zero());
        $extras = array_reduce($quotes, fn (Money $sum, PriceQuote|FixedQuote $quote) => $sum->plus($quote->extrasTotal), Money::zero());

        $discount = DiscountCalculator::total($discountType, $discountValue, $subtotal);
        $shares = DiscountCalculator::allocate($discount, $subtotals);

        $lines = array_map(
            fn (PriceQuote|FixedQuote $quote, Money $share) => new CalculatedLine($quote, $quote instanceof FixedQuote ? $quote->quantity : 1, $quote->subtotal, $share),
            $quotes,
            $shares,
        );

        return new self($lines, $subtotal, $extras, $discountType, $discountValue, $discount, $subtotal->minus($discount));
    }

    /** Ice creams of the order ("Helados", sales.items_count); fixed-price pieces and standalone toppings apart. */
    public function itemsCount(): int
    {
        return count(array_filter($this->lines, fn (CalculatedLine $line) => $line->isIceCream()));
    }

    /** Pieces of fixed-price products (2 brownies + 1 americano = 3). */
    public function otherPiecesCount(): int
    {
        return $this->piecesOf(SaleLineKind::Fixed);
    }

    /** Standalone toppings (P-47: 2 x Kiwi + 1 x Nuez = 3). */
    public function standaloneToppingsCount(): int
    {
        return $this->piecesOf(SaleLineKind::Topping);
    }

    private function piecesOf(SaleLineKind $kind): int
    {
        return array_sum(array_map(fn (CalculatedLine $line) => $line->kind() === $kind ? $line->quantity : 0, $this->lines));
    }
}
