<?php

namespace App\Http\Requests\Pos;

use App\Data\SaleInput;
use App\Enums\CategoryKind;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Http\Requests\Admin\PriceRules;
use App\Services\Pricing\Money;
use App\Services\Sales\OrderBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POS-07: only ids and typed values are accepted; amounts sent by the client
 * are ignored. The catalog rules are checked by OrderBuilder.
 */
class StoreSaleRequest extends FormRequest
{
    public const MAX_LINES = 30;

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.kind' => ['nullable', Rule::enum(CategoryKind::class)],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.quantity' => ['exclude_unless:lines.*.kind,fixed', 'required', 'integer', 'between:1,'.OrderBuilder::MAX_QUANTITY],
            'lines.*.size_id' => ['exclude_if:lines.*.kind,fixed', 'required', 'integer'],
            'lines.*.topping_mode' => ['exclude_if:lines.*.kind,fixed', 'required', 'string'],
            'lines.*.included' => ['exclude_if:lines.*.kind,fixed', 'present', 'array', 'max:'.PriceRules::MAX_INCLUDED],
            'lines.*.included.*' => ['exclude_if:lines.*.kind,fixed', 'integer'],
            'lines.*.extras' => ['exclude_if:lines.*.kind,fixed', 'present', 'array', 'max:'.(2 * OrderBuilder::MAX_EXTRAS)],
            'lines.*.extras.*.topping_id' => ['exclude_if:lines.*.kind,fixed', 'required', 'integer'],
            'lines.*.extras.*.category' => ['exclude_if:lines.*.kind,fixed', 'required', 'string'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => [Rule::requiredIf(fn () => $this->input('discount_type') !== DiscountType::None->value), 'nullable', 'string', 'regex:'.PriceRules::PATTERN],
            'discount_reason' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'cash_amount' => PriceRules::optional(),
            'card_amount' => PriceRules::optional(),
            'cash_received' => PriceRules::optional(),
        ];
    }

    public function attributes(): array
    {
        return [
            'lines' => 'productos',
            'discount_type' => 'tipo de descuento',
            'discount_value' => 'descuento',
            'discount_reason' => 'motivo del descuento',
            'payment_method' => 'método de pago',
            'cash_amount' => 'efectivo',
            'card_amount' => 'tarjeta',
            'cash_received' => 'efectivo recibido',
            'lines.*.note' => 'nota',
        ];
    }

    public function messages(): array
    {
        return [
            'discount_value.regex' => 'El descuento debe ser un número como 10 o 10.50.',
            'cash_amount.regex' => PriceRules::MESSAGE,
            'card_amount.regex' => PriceRules::MESSAGE,
            'cash_received.regex' => PriceRules::MESSAGE,
            'idempotency_key.*' => 'La orden no es válida. Recarga la página.',
            'lines.*.*' => 'Una línea de la orden no es válida. Quítala y vuelve a agregarla.',
        ];
    }

    public function toInput(): SaleInput
    {
        $money = fn (string $key) => $this->validated($key) === null ? null : Money::of($this->validated($key));

        return new SaleInput(
            idempotencyKey: $this->validated('idempotency_key'),
            lines: array_map(fn (array $line) => ($line['kind'] ?? null) === CategoryKind::Fixed->value ? [
                'kind' => CategoryKind::Fixed->value,
                'product_id' => (int) $line['product_id'],
                'quantity' => (int) $line['quantity'],
                'note' => $line['note'] ?? null,
            ] : [
                'kind' => CategoryKind::IceCream->value,
                'product_id' => (int) $line['product_id'],
                'size_id' => (int) $line['size_id'],
                'topping_mode' => $line['topping_mode'],
                'included' => array_map('intval', $line['included'] ?? []),
                'extras' => array_map(fn (array $extra) => ['topping_id' => (int) $extra['topping_id'], 'category' => $extra['category']], $line['extras'] ?? []),
                'note' => $line['note'] ?? null,
            ], $this->validated('lines')),
            paymentMethod: PaymentMethod::from($this->validated('payment_method')),
            discountType: DiscountType::from($this->validated('discount_type')),
            discountValue: $money('discount_value'),
            discountReason: $this->validated('discount_reason'),
            cashAmount: $money('cash_amount'),
            cardAmount: $money('card_amount'),
            cashReceived: $money('cash_received'),
        );
    }
}
