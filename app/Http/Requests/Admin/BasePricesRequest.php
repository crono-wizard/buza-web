<?php

namespace App\Http\Requests\Admin;

use App\Enums\ToppingMode;
use App\Models\Size;
use App\Models\SizePrice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * PRE-01, PRE-02, PRE-07: the whole base matrix ("Se vende" per size × mode,
 * P-42), the base extra prices and the base price of the fixed-price products
 * (empty = "Sin precio"). Unknown ids are ignored by UpdateBasePrices.
 * Access: role:admin.
 */
class BasePricesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // "Se vende" absent = sold (forms and clients before P-42).
        $this->merge([
            'size_prices' => collect((array) $this->input('size_prices', []))->map(fn ($row) => [
                ...(array) $row,
                'sold' => filter_var($row['sold'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ])->all(),
            'new_prices' => collect((array) $this->input('new_prices', []))->map(fn ($modes) => collect((array) $modes)->map(fn ($row) => [
                ...(array) $row,
                'sold' => filter_var($row['sold'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])->all())->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'size_prices' => ['required', 'array'],
            'size_prices.*.sold' => ['boolean'],
            'size_prices.*.price' => ['exclude_if:size_prices.*.sold,false', ...PriceRules::required()],
            'size_prices.*.included_toppings' => ['exclude_if:size_prices.*.sold,false', 'nullable', 'integer', 'between:0,'.PriceRules::MAX_INCLUDED],
            'new_prices' => ['array'],
            'new_prices.*' => ['array'],
            'new_prices.*.*.sold' => ['boolean'],
            'new_prices.*.*.price' => ['exclude_unless:new_prices.*.*.sold,true', ...PriceRules::required()],
            'new_prices.*.*.included_toppings' => ['exclude_unless:new_prices.*.*.sold,true', 'nullable', 'integer', 'between:0,'.PriceRules::MAX_INCLUDED],
            'categories' => ['required', 'array'],
            'categories.*.name' => ['required', 'string', 'max:40'],
            'categories.*.extra_price' => PriceRules::required(),
            'product_prices' => ['array'],
            'product_prices.*' => PriceRules::optional(),
        ];
    }

    /**
     * Every size keeps at least one mode sold.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sizePrices = $this->sizePrices();
            $newPrices = $this->newSizePrices();

            foreach (Size::with('prices')->get() as $size) {
                $sold = isset($newPrices[$size->id])
                    || $size->prices->contains(fn (SizePrice $price) => $sizePrices[$price->id]['sold'] ?? true);

                if (! $sold) {
                    $validator->errors()->add('size_prices', "{$size->name} debe venderse al menos en una modalidad: desactiva el tamaño si ya no se vende.");
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'size_prices.*.price' => 'precio',
            'size_prices.*.included_toppings' => 'incluidos',
            'new_prices.*.*.price' => 'precio',
            'new_prices.*.*.included_toppings' => 'incluidos',
            'categories.*.name' => 'nombre de la categoría',
            'categories.*.extra_price' => 'precio del extra',
            'product_prices.*' => 'precio del producto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'size_prices.*.price.regex' => PriceRules::MESSAGE,
            'new_prices.*.*.price.regex' => PriceRules::MESSAGE,
            'categories.*.extra_price.regex' => PriceRules::MESSAGE,
            'product_prices.*.regex' => PriceRules::MESSAGE,
        ];
    }

    /**
     * @return array<int, array{sold: bool, price: ?string, included_toppings: int}>
     */
    public function sizePrices(): array
    {
        return collect($this->validated('size_prices'))
            ->mapWithKeys(fn (array $row, $id) => [(int) $id => [
                'sold' => (bool) $row['sold'],
                'price' => $row['price'] ?? null,
                'included_toppings' => (int) ($row['included_toppings'] ?? 0),
            ]])
            ->all();
    }

    /**
     * Modes checked as "Se vende" that the size did not have.
     *
     * @return array<int, array<string, array{price: string, included_toppings: int}>>
     */
    public function newSizePrices(): array
    {
        return collect($this->validated('new_prices', []))
            ->map(fn (array $modes) => collect($modes)
                ->filter(fn (array $row, $mode) => $row['sold'] && ToppingMode::tryFrom((string) $mode) !== null)
                ->map(fn (array $row) => ['price' => $row['price'], 'included_toppings' => (int) ($row['included_toppings'] ?? 0)])
                ->all())
            ->filter()
            ->mapWithKeys(fn (array $modes, $sizeId) => [(int) $sizeId => $modes])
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

    /**
     * @return array<int, ?string>
     */
    public function productPrices(): array
    {
        return collect($this->validated('product_prices', []))
            ->mapWithKeys(fn (?string $value, $id) => [(int) $id => $value])
            ->all();
    }
}
