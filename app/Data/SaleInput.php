<?php

namespace App\Data;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Services\Pricing\Money;

/**
 * What the POS sends for a sale: catalog ids and the typed values only. Every
 * amount is recalculated by the server (POS-07).
 */
final readonly class SaleInput
{
    /**
     * @param  list<array<string, mixed>>  $lines  see OrderBuilder::build()
     */
    public function __construct(
        public string $idempotencyKey,
        public array $lines,
        public PaymentMethod $paymentMethod,
        public DiscountType $discountType = DiscountType::None,
        public ?Money $discountValue = null,
        public ?string $discountReason = null,
        public ?Money $cashAmount = null,
        public ?Money $cardAmount = null,
        public ?Money $cashReceived = null,
    ) {}
}
