<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\CreateSize;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SizeRequest;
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
        return view('gestion.admin.catalog.sizes.index', ['sizes' => Size::ordered()->with('prices')->get()]);
    }

    public function create(): View
    {
        return view('gestion.admin.catalog.sizes.create', ['size' => new Size(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(SizeRequest $request, CreateSize $createSize): RedirectResponse
    {
        $size = $createSize->handle($request->sizeData(), $request->prices());

        return redirect()->route('admin.sizes.index')->with('status', "Se creó el tamaño {$size->name}.");
    }

    public function edit(Size $size): View
    {
        return view('gestion.admin.catalog.sizes.edit', ['size' => $size]);
    }

    public function update(SizeRequest $request, Size $size): RedirectResponse
    {
        $size->update($request->sizeData());

        return redirect()->route('admin.sizes.index')->with('status', "Se guardó el tamaño {$size->name}.");
    }
}
