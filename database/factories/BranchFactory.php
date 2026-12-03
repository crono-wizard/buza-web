<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = fake()->unique()->regexify('[A-Z]{3}');
        $name = 'Sucursal '.$code;

        return [
            'code' => $code,
            'name' => $name,
            'slug' => Str::slug($name),
            'manual_folio_series' => $code.'-M',
            'ticket_paper_width' => 58,
            'sort_order' => 0,
            'is_active' => true,
            'show_on_website' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withIssuedFolios(): static
    {
        return $this->state(fn () => ['last_folio_number' => 15]);
    }
}
