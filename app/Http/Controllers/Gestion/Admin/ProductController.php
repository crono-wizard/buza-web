<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\CreateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Ice cream types (CAT-01). No destroy: they are deactivated (CAT-05).
 */
class ProductController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.catalog.products.index', ['products' => Product::ordered()->get()]);
    }

    public function create(): View
    {
        return view('gestion.admin.catalog.products.create', ['product' => new Product(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(ProductRequest $request, CreateProduct $createProduct): RedirectResponse
    {
        $product = $createProduct->handle($request->validated());

        return redirect()->route('admin.products.index')->with('status', "Se creó el producto {$product->name}.");
    }

    public function edit(Product $product): View
    {
        return view('gestion.admin.catalog.products.edit', ['product' => $product]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return redirect()->route('admin.products.index')->with('status', "Se guardó el producto {$product->name}.");
    }
}
