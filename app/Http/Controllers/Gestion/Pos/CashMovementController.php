<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Actions\CashSessions\RecordCashMovement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StoreCashMovementRequest;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CurrentCashSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * CAJ-10: withdrawal or expense of the open session of the active branch.
 */
class CashMovementController extends Controller
{
    public function __invoke(StoreCashMovementRequest $request, BranchContext $context, CurrentCashSession $sessions, RecordCashMovement $recordCashMovement): RedirectResponse
    {
        $session = $sessions->find($context->branch(), $request->user())
            ?? throw ValidationException::withMessages(['amount' => 'No hay caja abierta.']);

        $movement = $recordCashMovement->handle($request->user(), $session, $request->type(), $request->amount(), $request->validated('reason'));

        return redirect()->route('pos.cash.current')->with('status', "{$movement->type->label()} de \${$movement->amount} registrado.");
    }
}
