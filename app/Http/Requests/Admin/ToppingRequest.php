<?php

namespace App\Http\Requests\Admin;

use App\Models\Topping;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * CAT-03: topping with one or both categories. The name is unique (the
 * database collation also ignores case and accents). Access: role:admin.
 */
class ToppingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
            'category_ids' => array_values(array_filter((array) $this->input('category_ids', []), 'is_numeric')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $topping = $this->route('topping');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('toppings', 'name')->ignore($topping instanceof Topping ? $topping->id : null)],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['boolean'],
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['integer', 'exists:topping_categories,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['category_ids.required' => 'Elige al menos una categoría.'];
    }

    /**
     * @return array{name: string, sort_order: int, is_active: bool}
     */
    public function toppingData(): array
    {
        return [
            'name' => $this->validated('name'),
            'sort_order' => (int) $this->validated('sort_order'),
            'is_active' => (bool) $this->validated('is_active'),
        ];
    }

    /** @return list<int> */
    public function categoryIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->validated('category_ids'))));
    }
}
