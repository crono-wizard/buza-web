<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\CashSessions\ReopenCashSession;
use App\Data\CashReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Models\Branch;
use App\Models\CashSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * CAJ-08 (admin: every branch), reopening (CAJ-03, HU-14) and REP-04 list
 * with cash differences. {anyCashSession} skips BranchScope on purpose.
 */
class CashSessionController extends Controller
{
    public function index(ReportRequest $request): View
    {
        return view('gestion.admin.cash-sessions.index', [
            'sessions' => CashSession::acrossBranches()
                ->with(['branch', 'openedBy', 'closedBy'])
                ->whereBetween('business_date', [$request->from()->toDateString(), $request->to()->toDateString()])
                ->when($request->branchId(), fn ($query, $id) => $query->where('branch_id', $id))
                ->latest('business_date')->latest('id')
                ->paginate(50)->withQueryString(),
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'branches' => Branch::ordered()->get(['id', 'name']),
        ]);
    }

    public function show(CashSession $anyCashSession): View
    {
        $report = CashReport::for($anyCashSession);

        return view('gestion.admin.cash-sessions.show', [
            'report' => $report,
            'canReopen' => ! $anyCashSession->isOpen() && $anyCashSession->business_date->isToday(),
        ]);
    }

    public function print(CashSession $anyCashSession): View
    {
        return view('print.cash-report', ['report' => CashReport::for($anyCashSession), 'back' => route('admin.cash-sessions.show', $anyCashSession)]);
    }

    public function reopen(CashSession $anyCashSession, ReopenCashSession $reopenCashSession): RedirectResponse
    {
        $reopenCashSession->handle(request()->user(), $anyCashSession);

        return redirect()->route('admin.cash-sessions.show', $anyCashSession)
            ->with('status', 'Caja reabierta. El cierre anterior quedó en el historial.');
    }
}
