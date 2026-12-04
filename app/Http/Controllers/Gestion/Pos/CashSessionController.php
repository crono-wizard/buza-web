<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\OpenCashSession;
use App\Data\CashReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\CloseCashSessionRequest;
use App\Http\Requests\Pos\OpenCashSessionRequest;
use App\Models\CashSession;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CurrentCashSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * CAJ-01..09 in the active branch: open, live corte, close, closed cortes.
 * {cashSession} is resolved through BranchScope: another branch is a 404.
 */
class CashSessionController extends Controller
{
    public function current(BranchContext $context, CurrentCashSession $sessions): View|RedirectResponse
    {
        $session = $sessions->find($context->branch(), request()->user());

        if ($session === null) {
            return redirect()->route('gestion.home');
        }

        return view('pos.cash.current', ['report' => CashReport::for($session)]);
    }

    public function open(OpenCashSessionRequest $request, BranchContext $context, OpenCashSession $openCashSession): RedirectResponse
    {
        $openCashSession->handle($request->user(), $context->branch(), $request->openingFloat());

        return redirect()->route('gestion.home')->with('status', 'Caja abierta.');
    }

    public function close(CloseCashSessionRequest $request, BranchContext $context, CurrentCashSession $sessions, CloseCashSession $closeCashSession): RedirectResponse
    {
        $session = $sessions->find($context->branch(), $request->user())
            ?? throw ValidationException::withMessages(['counted_cash' => 'No hay caja abierta.']);

        $closeCashSession->handle($request->user(), $session, $request->countedCash());

        return redirect()->route('pos.cash.show', $session)->with('status', 'Caja cerrada. Este es el corte.');
    }

    public function history(): View
    {
        return view('pos.cash.history', [
            'sessions' => CashSession::with(['openedBy', 'closedBy'])->latest('business_date')->latest('id')->paginate(30),
        ]);
    }

    public function show(CashSession $cashSession): View
    {
        return view('pos.cash.show', ['report' => CashReport::for($cashSession)]);
    }

    public function print(CashSession $cashSession): View
    {
        return view('print.cash-report', ['report' => CashReport::for($cashSession), 'back' => route('pos.cash.show', $cashSession)]);
    }
}
