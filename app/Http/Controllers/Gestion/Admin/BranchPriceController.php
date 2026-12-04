<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Pricing\SetBranchPrices;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchPricesRequest;
use App\Models\Branch;
use App\Services\Pricing\PriceResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * PRE-03, PRE-04: prices of one branch: base, override and effective price,
 * highlighting the ones that differ from the base.
 */
class BranchPriceController extends Controller
{
    public function edit(Branch $branch, PriceResolver $prices): View
    {
        return view('gestion.admin.prices.branch', [
            'branch' => $branch,
            'sizeRows' => $prices->sizeRows($branch),
            'extraRows' => $prices->extraRows($branch),
            'productRows' => $prices->productRows($branch),
        ]);
    }

    public function update(BranchPricesRequest $request, Branch $branch, SetBranchPrices $setBranchPrices): RedirectResponse
    {
        $setBranchPrices->handle($branch, $request->overrides('size_prices'), $request->overrides('extra_prices'), $request->overrides('product_prices'));

        return redirect()->route('admin.branch-prices.edit', $branch)->with('status', "Se guardaron los precios de {$branch->name}.");
    }
}
