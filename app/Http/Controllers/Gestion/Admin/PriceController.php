<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Pricing\UpdateBasePrices;
use App\Enums\ToppingMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BasePricesRequest;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Product;
use App\Models\Size;
use App\Models\ToppingCategory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\View\View;

/**
 * Base price matrix (PRE-01, "Se vende" per size × mode P-42), base extra
 * prices (PRE-02) and base prices of fixed-price products (PRE-07), with the number of
 * branch overrides of each price and "Aplicar precio base a todas" (PRE-05).
 */
class PriceController extends Controller
{
    public function edit(): View
    {
        $sizes = Size::ordered()->with('prices')->get();
        $categories = ToppingCategory::ordered()->get();
        $sizeOverrides = BranchSizePrice::selectRaw('size_price_id, count(*) as total')->groupBy('size_price_id')->pluck('total', 'size_price_id');
        $products = Product::fixedPrice()->with('category')->get()
            ->sortBy(fn (Product $product) => [$product->category->sort_order, $product->category->name, $product->sort_order, $product->name])->values();
        $productOverrides = BranchProductPrice::selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id');
        $extraOverrides = BranchToppingCategoryPrice::selectRaw('topping_category_id, count(*) as total')->groupBy('topping_category_id')->pluck('total', 'topping_category_id');

        return view('gestion.admin.prices.edit', [
            'sizes' => $sizes,
            'categories' => $categories,
            'branches' => Branch::ordered()->get(),
            'sizeOverrides' => $sizeOverrides,
            'extraOverrides' => $extraOverrides,
            'products' => $products,
            'productOverrides' => $productOverrides,
            'applyRows' => [
                ...$this->applyRows($sizes, $categories, $sizeOverrides, $extraOverrides),
                ...$products->filter(fn (Product $product) => ($productOverrides[$product->id] ?? 0) > 0)->map(fn (Product $product) => [
                    'label' => "{$product->category->name} · {$product->name}",
                    'field' => 'product_id',
                    'id' => $product->id,
                    'count' => (int) $productOverrides[$product->id],
                    'disabled' => $product->price === null,
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * Prices that some branch overrides, for the PRE-05 buttons.
     *
     * @param  Collection<int, Size>  $sizes
     * @param  Collection<int, ToppingCategory>  $categories
     * @param  SupportCollection<int, int>  $sizeOverrides
     * @param  SupportCollection<int, int>  $extraOverrides
     * @return list<array{label: string, field: string, id: int, count: int}>
     */
    private function applyRows(Collection $sizes, Collection $categories, SupportCollection $sizeOverrides, SupportCollection $extraOverrides): array
    {
        $rows = [];

        foreach ($sizes as $size) {
            foreach (ToppingMode::cases() as $mode) {
                $price = $size->priceFor($mode);

                if ($price && ($sizeOverrides[$price->id] ?? 0) > 0) {
                    $rows[] = ['label' => "{$size->name} · {$mode->label()}", 'field' => 'size_price_id', 'id' => $price->id, 'count' => (int) $sizeOverrides[$price->id]];
                }
            }
        }

        foreach ($categories as $category) {
            if (($extraOverrides[$category->id] ?? 0) > 0) {
                $rows[] = ['label' => "Extra {$category->name}", 'field' => 'topping_category_id', 'id' => $category->id, 'count' => (int) $extraOverrides[$category->id]];
            }
        }

        return $rows;
    }

    public function update(BasePricesRequest $request, UpdateBasePrices $updateBasePrices): RedirectResponse
    {
        $updateBasePrices->handle($request->sizePrices(), $request->categories(), $request->productPrices(), $request->newSizePrices());

        return redirect()->route('admin.prices.edit')->with('status', 'Se guardaron los precios base.');
    }
}
