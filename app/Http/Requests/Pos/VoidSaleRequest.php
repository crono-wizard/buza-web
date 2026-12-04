<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ANU-01: the reason is required. Who may void is checked by VoidSale.
 */
class VoidSaleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['void_reason' => ['required', 'string', 'max:255']];
    }

    public function attributes(): array
    {
        return ['void_reason' => 'motivo'];
    }
}
