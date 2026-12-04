<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\UpdateCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\ProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * CAT-07: product categories (Helados, Panadería, Cafetería…). No destroy:
 * categories are deactivated.
 */
class CategoryController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.catalog.categories.index', [
            'categories' => ProductCategory::ordered()->withCount('products')->get(),
        ]);
    }

    public function create(): View
    {
        return view('gestion.admin.catalog.categories.create', ['category' => new ProductCategory(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(CategoryRequest $request, CreateCategory $createCategory): RedirectResponse
    {
        $category = $createCategory->handle($request->categoryData());

        return redirect()->route('admin.categories.index')->with('status', "Se creó la categoría {$category->name}.");
    }

    public function edit(ProductCategory $category): View
    {
        return view('gestion.admin.catalog.categories.edit', ['category' => $category]);
    }

    public function update(CategoryRequest $request, ProductCategory $category, UpdateCategory $updateCategory): RedirectResponse
    {
        $updateCategory->handle($category, $request->categoryData());

        return redirect()->route('admin.categories.index')->with('status', "Se guardó la categoría {$category->name}.");
    }
}
