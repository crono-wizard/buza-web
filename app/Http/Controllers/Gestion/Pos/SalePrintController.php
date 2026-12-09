<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Actions\Printing\RecordCashCopy;
use App\Enums\PrintType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\CashCopyPayloadRequest;
use App\Http\Requests\Printing\CashCopyRequest;
use App\Http\Requests\Printing\PrintRequest;
use App\Models\Sale;
use App\Services\Printing\HtmlTicketRenderer;
use App\Services\Printing\PrintJob;
use App\Services\Printing\SaleDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Tickets of a sale of the active branch (TIC-01..04): HTML page, print
 * requests and the copia de caja printed or skipped after the pause (P-48),
 * once per sale (409 when already recorded). {sale} is resolved through BranchScope.
 */
class SalePrintController extends Controller
{
    private const ALREADY_RECORDED = 'La copia de caja de esta venta ya quedó registrada.';

    /** HTML of one document (?tipo=cliente|caja|reimpresion, default reimpresion). No side effects. */
    public function show(Sale $sale, SaleDocuments $documents, HtmlTicketRenderer $html): Response
    {
        $type = PrintType::fromSlug(request()->query('tipo'));
        $type = in_array($type, [PrintType::Customer, PrintType::CashCopy], true) ? $type : PrintType::Reprint;

        return $html->render([$documents->for($sale, $type)]);
    }

    public function store(PrintRequest $request, Sale $sale, PrintJob $printJob): JsonResponse
    {
        return response()->json($printJob->handle(
            $request->user(), $sale, $request->job(), $request->driver(),
            fn (PrintType $type) => route('pos.sales.ticket', [$sale, 'tipo' => $type->slug()]),
            $request->feed(),
        ));
    }

    /** P-48: the copia de caja again, for the POS that reloaded during the pause. No side effects. */
    public function copyPayload(CashCopyPayloadRequest $request, Sale $sale, PrintJob $printJob): JsonResponse
    {
        abort_if($sale->hasCashCopyRecorded(), 409, self::ALREADY_RECORDED);

        return response()->json($printJob->deferredPayload(
            $sale, $request->driver(),
            fn (PrintType $type) => route('pos.sales.ticket', [$sale, 'tipo' => $type->slug()]),
            $request->feed(),
        ));
    }

    /** P-48: the POS printed (or skipped) the copia de caja it already had; only recorded here. */
    public function copy(CashCopyRequest $request, Sale $sale, RecordCashCopy $recordCashCopy): JsonResponse
    {
        $log = $recordCashCopy->handle($request->user(), $sale, $request->type(), $request->driver());
        abort_if($log === null, 409, self::ALREADY_RECORDED);

        return response()->json(['recorded' => $request->type()->value]);
    }
}
