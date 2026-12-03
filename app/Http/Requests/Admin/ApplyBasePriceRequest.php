<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PRE-05: which overrides to remove: one size × mode price, one extra price,
 * or all of them (neither). Access: role:admin.
 */
class ApplyBasePriceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'size_price_id' => ['nullable', 'integer', 'exists:size_prices,id', 'prohibits:topping_category_id'],
            'topping_category_id' => ['nullable', 'integer', 'exists:topping_categories,id'],
        ];
    }
}
