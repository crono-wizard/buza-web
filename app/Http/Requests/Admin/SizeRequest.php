<?php

namespace App\Http\Requests\Admin;

use App\Enums\ToppingMode;
use App\Http\Requests\Admin\Concerns\ValidatesAvailability;
use App\Models\Size;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * CAT-02: size. On create it also carries its four base prices (PRE-01); later
 * they are edited in the price matrix. Access: route group role:admin.
 */
class SizeRequest extends FormRequest
{
    use ValidatesAvailability;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
            // "Se vende" per mode (P-42): absent = sold, as before the field existed.
            'prices' => collect(ToppingMode::cases())->mapWithKeys(fn (ToppingMode $mode) => [$mode->value => [
                ...(array) $this->input("prices.{$mode->value}", []),
                'sold' => $this->boolean("prices.{$mode->value}.sold", ! $this->has("prices.{$mode->value}.sold")),
            ]])->all(),
        ]);
        $this->prepareAvailability();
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
            ...$this->availabilityRules(),
        ];

        if ($size instanceof Size) {
            return $rules;
        }

        foreach (ToppingMode::cases() as $mode) {
            $rules["prices.{$mode->value}.sold"] = ['boolean'];
            $rules["prices.{$mode->value}.price"] = ["exclude_unless:prices.{$mode->value}.sold,true", ...PriceRules::required()];
            $rules["prices.{$mode->value}.included_toppings"] = $mode->allowsToppings()
                ? ["exclude_unless:prices.{$mode->value}.sold,true", ...PriceRules::included()]
                : ['nullable'];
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

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->route('size') instanceof Size && ! collect($this->input('prices'))->contains(fn ($row) => $row['sold'] ?? false)) {
                $validator->errors()->add('prices', 'El tamaño debe venderse al menos en una modalidad.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['prices.*.price.regex' => PriceRules::MESSAGE, ...$this->availabilityMessages()];
    }

    /**
     * The modes the size is sold in, with their base price (P-42: a "Cono" may
     * have only some of them).
     *
     * @return array<string, array{price: string, included_toppings: int}>
     */
    public function prices(): array
    {
        return collect(ToppingMode::cases())
            ->filter(fn (ToppingMode $mode) => (bool) $this->validated("prices.{$mode->value}.sold"))
            ->mapWithKeys(fn (ToppingMode $mode) => [$mode->value => [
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
