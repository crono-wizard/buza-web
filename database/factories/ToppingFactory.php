<?php

namespace Database\Factories;

use App\Models\Topping;
use App\Models\ToppingCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Topping>
 */
class ToppingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Topping '.Str::upper(Str::random(6)),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /** Needs the fixed categories (ToppingCategorySeeder). */
    public function inCategories(string ...$codes): static
    {
        return $this->afterCreating(fn (Topping $topping) => $topping->categories()->sync(
            ToppingCategory::whereIn('code', $codes)->pluck('id'),
        ));
    }
}
