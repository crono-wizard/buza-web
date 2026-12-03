<?php

namespace App\Http\Requests\Admin;

use App\Enums\ToppingMode;
use App\Models\Size;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * CAT-02: size. On create it also carries its four base prices (PRE-01); later
 * they are edited in the price matrix. Access: route group role:admin.
 */
class SizeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $size = $this->route('size');

        $rules = [
            'name' => ['required', 'string', 'max:40', Rule::unique('sizes', 'name')->ignore($size instanceof Size ? $size->id : null)],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['boolean'],
        ];

        if ($size instanceof Size) {
            return $rules;
        }

        foreach (ToppingMode::cases() as $mode) {
            $rules["prices.{$mode->value}.price"] = PriceRules::required();
            $rules["prices.{$mode->value}.included_toppings"] = $mode->allowsToppings() ? PriceRules::included() : ['nullable'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect(ToppingMode::cases())->flatMap(fn (ToppingMode $mode) => [
            "prices.{$mode->value}.price" => "precio {$mode->label()}",
            "prices.{$mode->value}.included_toppings" => "incluidos {$mode->label()}",
        ])->all();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['prices.*.price.regex' => PriceRules::MESSAGE];
    }

    /**
     * @return array<string, array{price: string, included_toppings: int}>
     */
    public function prices(): array
    {
        return collect(ToppingMode::cases())->mapWithKeys(fn (ToppingMode $mode) => [$mode->value => [
            'price' => $this->validated("prices.{$mode->value}.price"),
            'included_toppings' => $mode->allowsToppings() ? (int) $this->validated("prices.{$mode->value}.included_toppings") : 0,
        ]])->all();
    }

    /**
     * @return array{name: string, sort_order: int, is_active: bool}
     */
    public function sizeData(): array
    {
        return [
            'name' => $this->validated('name'),
            'sort_order' => (int) $this->validated('sort_order'),
            'is_active' => (bool) $this->validated('is_active'),
        ];
    }
}
