<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Models\Branch;
use App\Services\Reports\SalesReport;
use Illuminate\View\View;

/**
 * REP-01 / REP-02: revenue per day and metrics of a period, per branch or total.
 */
class DashboardController extends Controller
{
    public function __invoke(ReportRequest $request, SalesReport $report): View
    {
        return view('gestion.dashboard', [
            ...$report->build($request->from(), $request->to(), $request->branchId(), $request->includeLegacy()),
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'includeLegacy' => $request->includeLegacy(),
            'branches' => Branch::ordered()->get(['id', 'name']),
        ]);
    }
}
