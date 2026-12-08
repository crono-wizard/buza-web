<?php

namespace App\Http\Controllers\Gestion\Admin;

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
 * Tickets of a sale of any branch for the admin (TIC-01..04). {anySale}
 * skips BranchScope on purpose.
 */
class SalePrintController extends Controller
{
    /** HTML of one document (?tipo=cliente|caja|reimpresion, default reimpresion). No side effects. */
    public function show(Sale $anySale, SaleDocuments $documents, HtmlTicketRenderer $html): Response
    {
        // P-45: a legacy sale is never printed as a new ticket.
        abort_if($anySale->isLegacy(), 403, 'Una venta del sistema anterior no se imprime.');

        $type = PrintType::fromSlug(request()->query('tipo'));
        $type = in_array($type, [PrintType::Customer, PrintType::CashCopy], true) ? $type : PrintType::Reprint;

        return $html->render([$documents->for($anySale, $type)]);
    }

    public function store(PrintRequest $request, Sale $anySale, PrintJob $printJob): JsonResponse
    {
        abort_if($anySale->isLegacy(), 403, 'Una venta del sistema anterior no se imprime.');

        return response()->json($printJob->handle(
            $request->user(), $anySale, $request->job(), $request->driver(),
            fn (PrintType $type) => route('admin.sales.ticket', [$anySale, 'tipo' => $type->slug()]),
            $request->feed(),
        ));
    }
}
