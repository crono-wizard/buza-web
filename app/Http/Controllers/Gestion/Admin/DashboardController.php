<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardRequest;
use App\Models\Branch;
use App\Services\Reports\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * REP-01 / REP-02: revenue per day and metrics of a period, per branch or total.
 * Opens on today; "Hoy" and "Este mes" are plain links that keep the branch and
 * the legacy filter.
 */
class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, SalesReport $report): View
    {
        [$from, $to] = [$request->from(), $request->to()];
        $today = now()->toImmutable()->startOfDay();

        return view('gestion.dashboard', [
            ...$report->build($from, $to, $request->branchId(), $request->includeLegacy()),
            'from' => $from,
            'to' => $to,
            'branchId' => $request->branchId(),
            'includeLegacy' => $request->includeLegacy(),
            'branches' => Branch::ordered()->get(['id', 'name']),
            'shortcuts' => [
                $this->shortcut('Hoy', $today, $today, $request, $from, $to),
                $this->shortcut('Este mes', $today->startOfMonth(), $today, $request, $from, $to),
            ],
        ]);
    }

    /**
     * @return array{label: string, url: string, active: bool}
     */
    private function shortcut(string $label, CarbonImmutable $start, CarbonImmutable $end, DashboardRequest $request, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'label' => $label,
            'url' => route('gestion.home', [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                ...array_filter(['branch_id' => $request->branchId()]),
                ...($request->includeLegacy() ? [] : ['include_legacy' => 0]),
            ]),
            'active' => $start->isSameDay($from) && $end->isSameDay($to),
        ];
    }
}
