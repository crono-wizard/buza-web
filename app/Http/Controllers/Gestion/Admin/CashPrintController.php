<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Enums\PrintType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\PrintRequest;
use App\Models\CashSession;
use App\Services\Printing\HtmlTicketRenderer;
use App\Services\Printing\PrintJob;
use App\Services\Printing\SaleDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Corte of a session of any branch for the admin (TIC-04, TIC-05).
 * {anyCashSession} skips BranchScope on purpose.
 */
class CashPrintController extends Controller
{
    /** HTML of the corte. No side effects. */
    public function show(CashSession $anyCashSession, SaleDocuments $documents, HtmlTicketRenderer $html): Response
    {
        return $html->render([$documents->for($anyCashSession, PrintType::CashReport)]);
    }

    public function store(PrintRequest $request, CashSession $anyCashSession, PrintJob $printJob): JsonResponse
    {
        return response()->json($printJob->handle(
            $request->user(), $anyCashSession, $request->job(), $request->driver(),
            fn () => route('admin.cash-sessions.print', $anyCashSession),
            $request->feed(),
        ));
    }
}
