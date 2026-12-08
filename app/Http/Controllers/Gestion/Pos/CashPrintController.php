<?php

namespace App\Http\Controllers\Gestion\Pos;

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
 * Corte of a session of the active branch (TIC-04, TIC-05). {cashSession}
 * is resolved through BranchScope.
 */
class CashPrintController extends Controller
{
    /** HTML of the corte. No side effects. */
    public function show(CashSession $cashSession, SaleDocuments $documents, HtmlTicketRenderer $html): Response
    {
        return $html->render([$documents->for($cashSession, PrintType::CashReport)]);
    }

    public function store(PrintRequest $request, CashSession $cashSession, PrintJob $printJob): JsonResponse
    {
        return response()->json($printJob->handle(
            $request->user(), $cashSession, $request->job(), $request->driver(),
            fn () => route('pos.cash.print', $cashSession),
            $request->feed(),
        ));
    }
}
