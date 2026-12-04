<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Actions\Sales\VoidSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\VoidSaleRequest;
use App\Models\Sale;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CurrentCashSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Sales of the active branch (POS, ANU-01..02): list of the open session,
 * detail, ticket and void. {sale} is resolved through BranchScope.
 */
class SaleController extends Controller
{
    public function index(BranchContext $context, CurrentCashSession $sessions): View
    {
        $session = $sessions->find($context->branch(), request()->user());

        return view('pos.sales.index', [
            'session' => $session,
            'sales' => $session ? $session->sales()->with('user')->latest('id')->get() : collect(),
        ]);
    }

    public function show(Sale $sale): View
    {
        $sale->load(['items.toppings', 'user', 'voidedBy', 'cashSession']);

        return view('pos.sales.show', [
            'sale' => $sale,
            'canVoid' => ! $sale->isVoided() && ($sale->cashSession->isOpen() || request()->user()->isAdmin()),
        ]);
    }

    public function ticket(Sale $sale): View
    {
        return view('print.ticket', ['sale' => $sale->load(['items.toppings', 'user', 'branch']), 'back' => route('pos.sales.show', $sale)]);
    }

    public function void(VoidSaleRequest $request, Sale $sale, VoidSale $voidSale): RedirectResponse
    {
        $voidSale->handle($request->user(), $sale, $request->validated('void_reason'));

        return redirect()->route('pos.sales.show', $sale)->with('status', "Venta {$sale->folio} anulada.");
    }
}
