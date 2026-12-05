<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ExportRequest;
use App\Http\Requests\Admin\ReportRequest;
use App\Models\Branch;
use App\Services\Reports\DiscountReport;
use App\Services\Reports\ProductMixReport;
use App\Services\Reports\SalesCsvExporter;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports of the administration (REP-03, REP-05, REP-07), by period and by
 * branch or all of them. Completed sales only (voids: their own section).
 */
class ReportController extends Controller
{
    public function index(ReportRequest $request): View
    {
        return view('gestion.admin.reports.index', [...$this->filters($request), 'types' => SalesCsvExporter::TYPES]);
    }

    public function products(ReportRequest $request, ProductMixReport $report): View
    {
        return view('gestion.admin.reports.products', [
            ...$this->filters($request),
            ...$report->build($request->from(), $request->to(), $request->branchId(), $request->includeLegacy()),
        ]);
    }

    public function discounts(ReportRequest $request, DiscountReport $report): View
    {
        return view('gestion.admin.reports.discounts', [
            ...$this->filters($request),
            ...$report->build($request->from(), $request->to(), $request->branchId(), $request->includeLegacy()),
        ]);
    }

    public function export(ExportRequest $request, SalesCsvExporter $exporter): StreamedResponse
    {
        [$type, $from, $to, $branchId, $includeLegacy] = [$request->type(), $request->from(), $request->to(), $request->branchId(), $request->includeLegacy()];

        return response()->streamDownload(function () use ($exporter, $type, $from, $to, $branchId, $includeLegacy) {
            $output = fopen('php://output', 'w');
            $exporter->write($output, $type, $from, $to, $branchId, $includeLegacy);
            fclose($output);
        }, $exporter->filename($type, $from, $to, $branchId), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(ReportRequest $request): array
    {
        return [
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'includeLegacy' => $request->includeLegacy(),
            'branches' => Branch::ordered()->get(['id', 'name']),
            'query' => [
                ...array_filter([
                    'from' => $request->from()->toDateString(),
                    'to' => $request->to()->toDateString(),
                    'branch_id' => $request->branchId(),
                ]),
                // REP-06: only sent when turned off (on is the default).
                ...($request->includeLegacy() ? [] : ['include_legacy' => 0]),
            ],
        ];
    }
}
