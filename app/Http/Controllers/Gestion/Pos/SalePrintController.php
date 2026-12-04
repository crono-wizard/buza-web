<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Enums\PrintType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Printing\PrintRequest;
use App\Models\Sale;
use App\Services\Printing\HtmlTicketRenderer;
use App\Services\Printing\PrintJob;
use App\Services\Printing\SaleDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Tickets of a sale of the active branch (TIC-01..04): HTML page and print
 * requests. {sale} is resolved through BranchScope.
 */
class SalePrintController extends Controller
{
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
        ));
    }
}
