<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PRE-03: overrides of one branch. Empty = use the base price.
 * Access: role:admin.
 */
class BranchPricesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'size_prices' => ['array'],
            'size_prices.*' => PriceRules::optional(),
            'extra_prices' => ['array'],
            'extra_prices.*' => PriceRules::optional(),
            'product_prices' => ['array'],
            'product_prices.*' => PriceRules::optional(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['size_prices.*' => 'precio', 'extra_prices.*' => 'precio del extra', 'product_prices.*' => 'precio del producto'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['size_prices.*.regex' => PriceRules::MESSAGE, 'extra_prices.*.regex' => PriceRules::MESSAGE, 'product_prices.*.regex' => PriceRules::MESSAGE];
    }

    /**
     * @return array<int, ?string>
     */
    public function overrides(string $key): array
    {
        return collect($this->validated($key, []))
            ->mapWithKeys(fn (?string $value, $id) => [(int) $id => $value])
            ->all();
    }
}
