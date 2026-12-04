<?php

namespace App\Services\Pricing;

use App\Enums\DiscountType;
use InvalidArgumentException;

/**
 * Discount rules of a sale (POS-05, arquitectura §7.2, legacy rule). Pure.
 *
 * - Percentage: round(subtotal × % / 100) to whole pesos, half up.
 * - Amount: round(amount) to whole pesos, half up; never above the subtotal.
 * - Either way the discount never exceeds the subtotal (100 % of $85.50 is $85.50).
 * - Prorating: each line but the last gets round(line / subtotal × discount)
 *   in whole pesos; the last line gets the remainder, so the parts add up.
 * - Staff cap: discount ≤ floor(subtotal × cap / 100) in whole pesos.
 */
final class DiscountCalculator
{
    /**
     * @param  Money  $value  the typed value: a percentage (10.5 → Money "10.50") or an amount
     *
     * @throws InvalidArgumentException percentage outside 0..100, negative amount or amount above the subtotal
     */
    public static function total(DiscountType $type, Money $value, Money $subtotal): Money
    {
        if ($type === DiscountType::None) {
            return Money::zero();
        }

        if ($value->isNegative()) {
            throw new InvalidArgumentException('El descuento no puede ser negativo.');
        }

        if ($type === DiscountType::Percent) {
            if ($value->cents > 10000) {
                throw new InvalidArgumentException('El porcentaje debe estar entre 0 y 100.');
            }

            // subtotal (cents) × percentage (hundredths) / 1 000 000 = pesos.
            $pesos = intdiv($subtotal->cents * $value->cents + 500000, 1000000);
        } else {
            if ($value->compare($subtotal) > 0) {
                throw new InvalidArgumentException('El descuento no puede ser mayor al subtotal.');
            }

            $pesos = intdiv($value->cents + 50, 100);
        }

        return Money::fromCents($pesos * 100)->min($subtotal);
    }

    /**
     * @param  list<Money>  $subtotals  line subtotals, in order
     * @return list<Money> discount of each line; they add up to $discount
     */
    public static function allocate(Money $discount, array $subtotals): array
    {
        $total = array_reduce($subtotals, fn (Money $sum, Money $line) => $sum->plus($line), Money::zero());

        if ($subtotals === [] || $discount->isZero() || $total->isZero()) {
            return array_map(fn () => Money::zero(), $subtotals);
        }

        $shares = [];
        $assigned = Money::zero();
        $last = count($subtotals) - 1;

        foreach ($subtotals as $index => $line) {
            if ($index === $last) {
                $shares[] = $discount->minus($assigned);

                break;
            }

            // round(line / total × discount) in whole pesos, half up.
            $pesos = intdiv(2 * $line->cents * $discount->cents + 100 * $total->cents, 200 * $total->cents);
            $share = Money::fromCents($pesos * 100);
            $shares[] = $share;
            $assigned = $assigned->plus($share);
        }

        return $shares;
    }

    /** Largest discount the staff may give with a cap of $capPercent % (whole pesos, down). */
    public static function cap(Money $subtotal, int $capPercent): Money
    {
        return Money::fromCents(intdiv($subtotal->cents * $capPercent, 10000) * 100);
    }
}
