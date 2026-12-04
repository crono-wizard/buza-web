<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * CAT-07: product category (create and edit). Access: route group role:admin.
 */
class CategoryRequest extends FormRequest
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
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('product_categories', 'name')->ignore($category instanceof ProductCategory ? $category->id : null)],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, sort_order: int, is_active: bool}
     */
    public function categoryData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'sort_order' => (int) $this->validated('sort_order'),
            'is_active' => (bool) $this->validated('is_active'),
        ];
    }
}
