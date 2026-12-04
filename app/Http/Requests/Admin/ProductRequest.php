<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesAvailability;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * CAT-01, CAT-08, CAT-09: product (create and edit): category, data and the
 * branches where it is sold. The price is captured in /admin/precios. A
 * product never moves between Helados and a fixed-price category. Without
 * category_id: Helados on create, unchanged on edit. Access: role:admin.
 */
class ProductRequest extends FormRequest
{
    use ValidatesAvailability;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_active' => $this->boolean('is_active'),
            'show_on_website' => $this->boolean('show_on_website'),
        ]);
        $this->prepareAvailability();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'exists:product_categories,id'],
            'name' => ['required', 'string', 'max:80', Rule::unique('products', 'name')->ignore($this->product()?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['boolean'],
            'show_on_website' => ['boolean'],
            ...$this->availabilityRules(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $product = $this->product();

            if ($validator->errors()->isNotEmpty() || $product === null) {
                return;
            }

            if ($this->category()->isIceCream() !== $product->category->isIceCream()) {
                $validator->errors()->add('category_id', 'Un helado no puede pasar a una categoría de precio por producto, ni al revés.');
            }
        }];
    }

    public function messages(): array
    {
        return $this->availabilityMessages();
    }

    public function category(): ProductCategory
    {
        $id = $this->validated('category_id');

        return $id !== null ? ProductCategory::findOrFail($id) : ($this->product()?->category ?? ProductCategory::iceCream());
    }

    /**
     * @return array{name: string, description: ?string, sort_order: int, is_active: bool, show_on_website: bool}
     */
    public function productData(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'description' => $this->validated('description'),
            'sort_order' => (int) $this->validated('sort_order'),
            'is_active' => (bool) $this->validated('is_active'),
            'show_on_website' => (bool) $this->validated('show_on_website'),
        ];
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }
}
