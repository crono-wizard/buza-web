<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\CashSessions\ReopenCashSession;
use App\Data\CashReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CashSessionsRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Services\Reports\CashSessionsReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * CAJ-08 (admin: every branch), reopening (CAJ-03, HU-14) and REP-04 list
 * with cash differences. {anyCashSession} skips BranchScope on purpose.
 */
class CashSessionController extends Controller
{
    public function index(CashSessionsRequest $request, CashSessionsReport $report): View
    {
        $query = $report->query($request->from(), $request->to(), $request->branchId(), $request->filter());

        return view('gestion.admin.cash-sessions.index', [
            'sessions' => (clone $query)
                ->with(['branch', 'openedBy', 'closedBy'])
                ->latest('business_date')->latest('id')
                ->paginate(50)->withQueryString(),
            'summary' => $report->summary($query),
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'filter' => $request->filter(),
            'filters' => CashSessionsReport::FILTERS,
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

    public function reopen(CashSession $anyCashSession, ReopenCashSession $reopenCashSession): RedirectResponse
    {
        $reopenCashSession->handle(request()->user(), $anyCashSession);

        return redirect()->route('admin.cash-sessions.show', $anyCashSession)
            ->with('status', 'Caja reabierta. El cierre anterior quedó en el historial.');
    }
}
