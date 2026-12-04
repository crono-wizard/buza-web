<?php

namespace App\Services\Sales;

use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\PriceResolver;

/**
 * Data for the POS screen (POS-02, POS-03): active catalog with the effective
 * prices of the branch, for the live breakdown only. The server prices the
 * sale again when it is confirmed.
 */
class PosCatalog
{
    public function __construct(private PriceResolver $prices) {}

    /**
     * @return array<string, mixed>
     */
    public function forBranch(Branch $branch): array
    {
        $overrides = collect($this->prices->sizeRows($branch))->keyBy('id');
        $extraPrices = $this->prices->extraPrices($branch);

        return [
            'products' => Product::active()->ordered()->get(['id', 'name'])->map->only(['id', 'name'])->values(),
            'sizes' => Size::active()->ordered()->with('prices')->get()->map(fn (Size $size) => [
                'id' => $size->id,
                'name' => $size->name,
                'prices' => collect(ToppingMode::cases())
                    ->filter(fn (ToppingMode $mode) => $size->priceFor($mode) !== null)
                    ->mapWithKeys(fn (ToppingMode $mode) => [$mode->value => [
                        'price' => $overrides[$size->priceFor($mode)->id]->effective()->toDecimal(),
                        'included' => $size->priceFor($mode)->included_toppings,
                    ]]),
            ])->values(),
            'modes' => collect(ToppingMode::cases())->map(fn (ToppingMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
                'categories' => $mode->categoryCodes(),
            ])->values(),
            'categories' => ToppingCategory::ordered()->get()->map(fn (ToppingCategory $category) => [
                'code' => $category->code,
                'name' => $category->name,
                'extraPrice' => $extraPrices[$category->code]->toDecimal(),
            ])->values(),
            'toppings' => Topping::active()->ordered()->with('categories')->get()->map(fn (Topping $topping) => [
                'id' => $topping->id,
                'name' => $topping->name,
                'categories' => $topping->categories->pluck('code')->values(),
            ])->values(),
        ];
    }
}
