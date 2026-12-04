<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Sales\VoidSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Http\Requests\Pos\VoidSaleRequest;
use App\Models\Branch;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Sales of every branch for the admin (ANU-02: void always, also after the
 * closing). {anySale} skips BranchScope on purpose.
 */
class SaleController extends Controller
{
    public function index(ReportRequest $request): View
    {
        return view('gestion.admin.sales.index', [
            'sales' => Sale::acrossBranches()
                ->with(['branch', 'user'])
                ->whereBetween('business_date', [$request->from()->toDateString(), $request->to()->toDateString()])
                ->when($request->branchId(), fn ($query, $id) => $query->where('branch_id', $id))
                ->latest('sold_at')->latest('id')
                ->paginate(50)->withQueryString(),
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'branches' => Branch::ordered()->get(['id', 'name']),
        ]);
    }

    public function show(Sale $anySale): View
    {
        return view('gestion.admin.sales.show', [
            'sale' => $anySale->load(['items.toppings', 'user', 'voidedBy', 'cashSession', 'branch']),
        ]);
    }

    public function ticket(Sale $anySale): View
    {
        return view('print.ticket', ['sale' => $anySale->load(['items.toppings', 'user', 'branch']), 'back' => route('admin.sales.show', $anySale)]);
    }

    public function void(VoidSaleRequest $request, Sale $anySale, VoidSale $voidSale): RedirectResponse
    {
        $voidSale->handle($request->user(), $anySale, $request->validated('void_reason'));

        return redirect()->route('admin.sales.show', $anySale)->with('status', "Venta {$anySale->folio} anulada.");
    }
}
