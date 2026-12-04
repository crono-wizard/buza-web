<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Helado '.Str::upper(Str::random(6));

        return [
            'category_id' => fn () => ProductCategory::iceCream()->id,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'sort_order' => 0,
            'is_active' => true,
            'show_on_website' => false,
        ];
    }

    /** A fixed-price product of the given category, with an optional base price. */
    public function fixed(ProductCategory $category, ?string $price = null): static
    {
        return $this->state(fn () => ['category_id' => $category->id, 'price' => $price]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
