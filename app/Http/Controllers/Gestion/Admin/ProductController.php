<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Products by category (CAT-01, CAT-08): ice cream types in Helados and
 * fixed-price products in the other categories. No destroy: they are
 * deactivated (CAT-05). Prices are captured in /admin/precios.
 */
class ProductController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.catalog.products.index', [
            'categories' => ProductCategory::ordered()
                ->with(['products' => fn ($query) => $query->ordered()->withCount('branchPrices')->with('branches:id,name')])
                ->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $category = ProductCategory::find($request->integer('categoria')) ?? ProductCategory::iceCream();

        return view('gestion.admin.catalog.products.create', [
            ...$this->formData(),
            'product' => (new Product(['is_active' => true, 'sort_order' => 0]))->setRelation('category', $category)->forceFill(['category_id' => $category->id]),
        ]);
    }

    public function store(ProductRequest $request, CreateProduct $createProduct): RedirectResponse
    {
        $product = $createProduct->handle($request->productData(), $request->category(), $request->availability());

        return redirect()->route('admin.products.index')->with('status', "Se creó el producto {$product->name}.");
    }

    public function edit(Product $product): View
    {
        return view('gestion.admin.catalog.products.edit', [...$this->formData(), 'product' => $product->load(['category', 'branches'])]);
    }

    public function update(ProductRequest $request, Product $product, UpdateProduct $updateProduct): RedirectResponse
    {
        $updateProduct->handle($product, $request->productData(), $request->category(), $request->availability());

        return redirect()->route('admin.products.index')->with('status', "Se guardó el producto {$product->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'categories' => ProductCategory::ordered()->get(),
            'branches' => Branch::ordered()->get(['id', 'name']),
        ];
    }
}
