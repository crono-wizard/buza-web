<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Pricing\ApplyBasePriceToAllBranches;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApplyBasePriceRequest;
use App\Models\Product;
use App\Models\SizePrice;
use App\Models\ToppingCategory;
use Illuminate\Http\RedirectResponse;

/**
 * PRE-05: "Aplicar precio base a todas" (one price or all). The browser asks
 * for confirmation first (confirmSubmit).
 */
class ApplyBasePriceController extends Controller
{
    public function __invoke(ApplyBasePriceRequest $request, ApplyBasePriceToAllBranches $apply): RedirectResponse
    {
        $removed = $apply->handle(
            $request->filled('size_price_id') ? SizePrice::findOrFail($request->integer('size_price_id')) : null,
            $request->filled('topping_category_id') ? ToppingCategory::findOrFail($request->integer('topping_category_id')) : null,
            $request->filled('product_id') ? Product::findOrFail($request->integer('product_id')) : null,
        );

        $status = $removed === 0
            ? 'Ninguna sucursal tenía precios propios: ya usan el precio base.'
            : "Se aplicó el precio base en todas las sucursales ({$removed} ".($removed === 1 ? 'precio propio eliminado' : 'precios propios eliminados').').';

        return redirect()->route('admin.prices.edit')->with('status', $status);
    }
}
