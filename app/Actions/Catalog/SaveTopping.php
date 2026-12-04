<?php

namespace App\Actions\Catalog;

use App\Enums\ActivityAction;
use App\Models\Topping;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * CAT-03: creates or updates a topping and its categories (one or both).
 */
class SaveTopping
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @param  array{name: string, sort_order: int, is_active: bool}  $data
     * @param  list<int>  $categoryIds  at least one
     */
    public function handle(Topping $topping, array $data, array $categoryIds): Topping
    {
        return DB::transaction(function () use ($topping, $data, $categoryIds) {
            $isNew = ! $topping->exists;
            $before = $isNew ? [] : $this->state($topping);

            $topping->fill($data)->save();
            $topping->categories()->sync($categoryIds);

            $after = $this->state($topping);

            if ($isNew) {
                $this->activity->log(ActivityAction::ToppingCreated, $topping, $after);
            } elseif (($changes = $this->activity->diff($before, $after)) !== []) {
                $this->activity->log(ActivityAction::forCatalogUpdate('topping', $changes), $topping, $changes);
            }

            return $topping;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Topping $topping): array
    {
        return [
            ...$this->activity->snapshot($topping, $topping->getFillable()),
            'categories' => $topping->categories()->orderBy('name')->pluck('name')->all(),
        ];
    }
}
