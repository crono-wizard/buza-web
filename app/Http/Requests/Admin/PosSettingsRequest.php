<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POS-05: staff discount cap, 0..100 % of the subtotal; empty = no cap.
 */
class PosSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['discount_max_percent' => ['nullable', 'integer', 'between:0,100']];
    }

    public function attributes(): array
    {
        return ['discount_max_percent' => 'tope de descuento'];
    }
}
