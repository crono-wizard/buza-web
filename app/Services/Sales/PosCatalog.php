<?php

namespace App\Services\Sales;

use App\Enums\CategoryKind;
use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use App\Services\Pricing\Money;
use App\Services\Pricing\PriceResolver;

/**
 * Data for the POS screen (POS-02, POS-03, POS-12): one tab per active
 * category with what the branch sells (CAT-09): Helados with its products,
 * sizes and toppings; the other categories with their fixed-price products
 * and effective price (null = "Sin precio", not sellable, P-42). Prices are
 * for the live breakdown only: the server prices the sale again.
 * P-47: a "Toppings" tab (standalone toppings) right after Helados, when some
 * topping category has an extra price above $0 in the branch and there are
 * active toppings.
 */
class PosCatalog
{
    /** Not a product category: standalone toppings, charged at their extra price. */
    public const TOPPINGS_TAB = ['id' => 'toppings', 'name' => 'Toppings', 'kind' => 'toppings', 'products' => []];

    public function __construct(private PriceResolver $prices) {}

    /**
     * @param  list<array<string, mixed>>  $tabs
     * @param  array<string, Money>  $extraPrices
     * @return list<array<string, mixed>>
     */
    private function withToppingsTab(array $tabs, array $extraPrices): array
    {
        $sellable = collect($extraPrices)->contains(fn (Money $price) => $price->isPositive()) && Topping::active()->exists();

        if (! $sellable) {
            return $tabs;
        }

        $after = collect($tabs)->search(fn (array $tab) => $tab['kind'] === CategoryKind::IceCream->value);
        array_splice($tabs, $after === false ? 0 : $after + 1, 0, [self::TOPPINGS_TAB]);

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    public function forBranch(Branch $branch): array
    {
        $overrides = collect($this->prices->sizeRows($branch))->keyBy('id');
        $extraPrices = $this->prices->extraPrices($branch);
        $categories = ProductCategory::active()->ordered()->get();
        $products = Product::active()->availableIn($branch)->whereIn('category_id', $categories->modelKeys())->ordered()->get();
        $fixedPrices = $this->prices->productPrices($branch, $products);
        $iceCream = $categories->first(fn (ProductCategory $category) => $category->isIceCream());

        $tabs = $categories
            ->map(fn (ProductCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'kind' => $category->kind->value,
                'products' => $category->isIceCream() ? [] : $products->where('category_id', $category->id)->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'price' => $fixedPrices[$product->id]?->toDecimal(),
                ])->values()->all(),
            ])
            ->filter(fn (array $tab) => $tab['kind'] === CategoryKind::IceCream->value || $tab['products'] !== [])
            ->values()
            ->all();

        return [
            'tabs' => $this->withToppingsTab($tabs, $extraPrices),
            'products' => $iceCream === null ? [] : $products->where('category_id', $iceCream->id)->map->only(['id', 'name'])->values(),
            'sizes' => Size::active()->availableIn($branch)->ordered()->with('prices')->get()->map(fn (Size $size) => [
                'id' => $size->id,
                'name' => $size->name,
                'prices' => collect(ToppingMode::cases())
                    ->filter(fn (ToppingMode $mode) => $size->priceFor($mode) !== null)
                    ->mapWithKeys(fn (ToppingMode $mode) => [$mode->value => [
                        'price' => $overrides[$size->priceFor($mode)->id]->effective()?->toDecimal(),
                        'included' => $size->priceFor($mode)->included_toppings,
                    ]]),
            ])->values(),
            'modes' => collect(ToppingMode::cases())->map(fn (ToppingMode $mode) => [
                'value' => $mode->value,
                'label' => $mode->label(),
                'categories' => $mode->categoryCodes(),
                'extras' => $mode->extraCategoryCodes(),
            ])->values(),
            'categories' => ToppingCategory::ordered()->get()->map(fn (ToppingCategory $category) => [
                'code' => $category->code,
                'name' => $category->name,
                'extraPrice' => $extraPrices[$category->code]->toDecimal(),
                // P-47: a $0 extra price means "not sold standalone" in this branch.
                'standalone' => $extraPrices[$category->code]->isPositive(),
                'extraLabel' => $category->extraLabel(),
            ])->values(),
            'toppings' => Topping::active()->ordered()->with('categories')->get()->map(fn (Topping $topping) => [
                'id' => $topping->id,
                'name' => $topping->name,
                'categories' => $topping->categories->pluck('code')->values(),
            ])->values(),
        ];
    }
}
