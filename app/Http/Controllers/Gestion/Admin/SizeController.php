<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\CreateSize;
use App\Actions\Catalog\UpdateSize;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SizeRequest;
use App\Models\Branch;
use App\Models\Size;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Sizes (CAT-02). Prices are set on create and then edited in the price
 * matrix (/admin/precios). No destroy: they are deactivated (CAT-05).
 */
class SizeController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.catalog.sizes.index', ['sizes' => Size::ordered()->with(['prices', 'branches:id,name'])->get()]);
    }

    public function create(): View
    {
        return view('gestion.admin.catalog.sizes.create', ['size' => new Size(['is_active' => true, 'sort_order' => 0]), 'branches' => Branch::ordered()->get(['id', 'name'])]);
    }

    public function store(SizeRequest $request, CreateSize $createSize): RedirectResponse
    {
        $size = $createSize->handle($request->sizeData(), $request->prices(), $request->availability());

        return redirect()->route('admin.sizes.index')->with('status', "Se creó el tamaño {$size->name}.");
    }

    public function edit(Size $size): View
    {
        return view('gestion.admin.catalog.sizes.edit', ['size' => $size->load('branches'), 'branches' => Branch::ordered()->get(['id', 'name'])]);
    }

    public function update(SizeRequest $request, Size $size, UpdateSize $updateSize): RedirectResponse
    {
        $updateSize->handle($size, $request->sizeData(), $request->availability());

        return redirect()->route('admin.sizes.index')->with('status', "Se guardó el tamaño {$size->name}.");
    }
}
