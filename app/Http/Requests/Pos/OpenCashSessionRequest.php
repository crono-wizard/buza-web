<?php

namespace App\Http\Requests\Pos;

use App\Http\Requests\Admin\PriceRules;
use App\Services\Pricing\Money;
use Illuminate\Foundation\Http\FormRequest;

/**
 * CAJ-01: the opening float is required and may be 0.
 */
class OpenCashSessionRequest extends FormRequest
{
    public function rules(): array
    {
        return ['opening_float' => PriceRules::required()];
    }

    public function attributes(): array
    {
        return ['opening_float' => 'fondo inicial'];
    }

    public function messages(): array
    {
        return ['opening_float.regex' => PriceRules::MESSAGE];
    }

    public function openingFloat(): Money
    {
        return Money::of($this->validated('opening_float'));
    }
}
