<?php

namespace App\Data;

use App\Enums\PaymentMethod;
use App\Services\Pricing\Money;
use Illuminate\Validation\ValidationException;

/**
 * POS-06: how a total is paid. Cash: all cash, optional cash received (≥ total)
 * for the change. Card: all card. Pago mixto: the cash part is typed and the
 * card part is the rest; both must be above 0 so they add up exactly.
 */
final readonly class Payment
{
    private function __construct(
        public PaymentMethod $method,
        public Money $cash,
        public Money $card,
        public ?Money $cashReceived,
    ) {}

    /**
     * @throws ValidationException
     */
    public static function resolve(PaymentMethod $method, Money $total, ?Money $cashAmount = null, ?Money $cardAmount = null, ?Money $cashReceived = null): self
    {
        if ($method === PaymentMethod::Card) {
            return new self($method, Money::zero(), $total, null);
        }

        if ($method === PaymentMethod::Mixed) {
            if ($cashAmount === null || $cardAmount === null || ! $cashAmount->isPositive() || ! $cardAmount->isPositive()) {
                throw ValidationException::withMessages(['cash_amount' => 'En pago mixto el efectivo y la tarjeta deben ser mayores a 0.']);
            }

            if (! $cashAmount->plus($cardAmount)->equals($total)) {
                throw ValidationException::withMessages(['cash_amount' => 'En pago mixto, efectivo + tarjeta debe ser exactamente el total ('.$total->format().').']);
            }

            $cash = $cashAmount;
        } else {
            $cash = $total;
        }

        if ($cashReceived !== null && $cashReceived->compare($cash) < 0) {
            throw ValidationException::withMessages(['cash_received' => 'El efectivo recibido no alcanza ('.$cash->format().').']);
        }

        return new self($method, $cash, $total->minus($cash), $cashReceived);
    }

    public function change(): ?Money
    {
        return $this->cashReceived?->minus($this->cash);
    }
}
