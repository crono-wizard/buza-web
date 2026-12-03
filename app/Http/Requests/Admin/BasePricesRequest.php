<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PRE-01, PRE-02: the whole base matrix and the base extra prices.
 * Unknown ids are ignored by UpdateBasePrices. Access: role:admin.
 */
class BasePricesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'size_prices' => ['required', 'array'],
            'size_prices.*.price' => PriceRules::required(),
            'size_prices.*.included_toppings' => ['nullable', 'integer', 'between:0,'.PriceRules::MAX_INCLUDED],
            'categories' => ['required', 'array'],
            'categories.*.name' => ['required', 'string', 'max:40'],
            'categories.*.extra_price' => PriceRules::required(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'size_prices.*.price' => 'precio',
            'size_prices.*.included_toppings' => 'incluidos',
            'categories.*.name' => 'nombre de la categoría',
            'categories.*.extra_price' => 'precio del extra',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'size_prices.*.price.regex' => PriceRules::MESSAGE,
            'categories.*.extra_price.regex' => PriceRules::MESSAGE,
        ];
    }

    /**
     * @return array<int, array{price: string, included_toppings: int}>
     */
    public function sizePrices(): array
    {
        return collect($this->validated('size_prices'))
            ->mapWithKeys(fn (array $row, $id) => [(int) $id => [
                'price' => $row['price'],
                'included_toppings' => (int) ($row['included_toppings'] ?? 0),
            ]])
            ->all();
    }

    /**
     * @return array<int, array{name: string, extra_price: string}>
     */
    public function categories(): array
    {
        return collect($this->validated('categories'))
            ->mapWithKeys(fn (array $row, $id) => [(int) $id => [
                'name' => trim($row['name']),
                'extra_price' => $row['extra_price'],
            ]])
            ->all();
    }
}
