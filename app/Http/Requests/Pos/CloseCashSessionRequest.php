<?php

namespace App\Http\Requests\Pos;

use App\Http\Requests\Admin\PriceRules;
use App\Services\Pricing\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * CAJ-05: counting the cash is optional.
 */
class CloseCashSessionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['counted_cash' => PriceRules::optional()];
    }

    public function attributes(): array
    {
        return ['counted_cash' => 'efectivo contado'];
    }

    public function messages(): array
    {
        return ['counted_cash.regex' => PriceRules::MESSAGE];
    }

    public function countedCash(): ?Money
    {
        $value = $this->validated('counted_cash');

        return $value === null ? null : Money::of($value);
    }
}
