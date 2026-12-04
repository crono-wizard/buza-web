<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Enums\ToppingMode;
use App\Models\Size;
use App\Services\Audit\ActivityLogger;
use App\Services\Catalog\BranchAvailability;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CAT-02 / PRE-01: creates a size with a base price for each topping mode it
 * is sold in (all four, or only some: a "Cono" with none and sweet, P-42).
 * "Sin toppings" never includes toppings. Sold in every branch unless given.
 */
class CreateSize
{
    public function __construct(
        private ActivityLogger $activity,
        private BranchAvailability $availability,
    ) {}

    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     * @param  array<string, array{price: string, included_toppings: int}>  $prices  by topping mode value, only the modes sold
     * @param  array{all_branches: bool, branch_ids: list<int>}|null  $availability  null = all branches
     */
    public function handle(array $data, array $prices, ?array $availability = null): Size
    {
        if ($prices === []) {
            throw new InvalidArgumentException('El tamaño debe venderse al menos en una modalidad.');
        }

        return DB::transaction(function () use ($data, $prices, $availability) {
            $size = Size::create($data);

            foreach (ToppingMode::cases() as $mode) {
                if (! isset($prices[$mode->value])) {
                    continue;
                }

                $size->prices()->create([
                    'topping_mode' => $mode,
                    'price' => $prices[$mode->value]['price'],
                    'included_toppings' => $mode->allowsToppings() ? $prices[$mode->value]['included_toppings'] : 0,
                ]);
            }

            $this->availability->sync($size, $availability ?? ['all_branches' => true, 'branch_ids' => []]);

            $this->activity->log(ActivityAction::SizeCreated, $size, [
                ...$this->activity->snapshot($size, $size->getFillable()),
                'prices' => $size->prices()->get()->mapWithKeys(fn ($price) => [
                    $price->topping_mode->value => ['price' => (string) $price->price, 'included_toppings' => $price->included_toppings],
                ])->all(),
                ...$this->availability->state($size),
            ]);

            return $size;
        });
    }
}
