<?php

namespace App\Http\Requests\Pos;

use App\Enums\CashMovementType;
use App\Http\Requests\Admin\PriceRules;
use App\Services\Pricing\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * CAJ-10: who may record it is checked by RecordCashMovement.
 */
class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin() || $this->user()->can_record_cash_movements;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => PriceRules::required(),
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['type' => 'tipo', 'amount' => 'monto', 'reason' => 'motivo'];
    }

    public function messages(): array
    {
        return ['amount.regex' => PriceRules::MESSAGE];
    }

    public function type(): CashMovementType
    {
        return CashMovementType::from($this->validated('type'));
    }

    public function amount(): Money
    {
        return Money::of($this->validated('amount'));
    }
}
