<?php

namespace Database\Factories;

use App\Enums\ToppingMode;
use App\Models\Size;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Size>
 */
class SizeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Tamaño '.Str::upper(Str::random(6)),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * The four base prices (like Chico by default).
     *
     * @param  array<string, array{0: string, 1: int}>  $prices  by mode value: [price, included]
     */
    public function withPrices(array $prices = []): static
    {
        $prices += [
            'none' => ['75.00', 0],
            'sweet' => ['85.00', 2],
            'healthy' => ['95.00', 2],
            'mixed' => ['95.00', 2],
        ];

        return $this->afterCreating(function (Size $size) use ($prices) {
            foreach (ToppingMode::cases() as $mode) {
                $size->prices()->create([
                    'topping_mode' => $mode,
                    'price' => $prices[$mode->value][0],
                    'included_toppings' => $prices[$mode->value][1],
                ]);
            }
        });
    }
}
