<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use App\Services\Branches\BranchContext;
use App\Services\Printing\EscPosTicketRenderer;
use App\Services\Printing\HtmlTicketRenderer;
use App\Services\Printing\TicketDocumentBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * TIC-08: print settings of this device (driver, pause between ticket and
 * copia de caja and paper feed, all in localStorage; P-48) and the test page,
 * in the paper width of the active branch (58 mm without one) and with the
 * device's feed (?avance=, clamped to 0..MAX_FEED). Test prints are not
 * recorded: they have no sale nor corte.
 */
class PrinterSettingsController extends Controller
{
    public function show(): View
    {
        return view('gestion.printing.settings', [
            'testHtmlUrl' => route('printing.test', ['formato' => 'html']),
            'testEscPosUrl' => route('printing.test', ['formato' => 'escpos']),
        ]);
    }

    public function test(BranchContext $context, TicketDocumentBuilder $builder, HtmlTicketRenderer $html, EscPosTicketRenderer $escPos): Response|JsonResponse
    {
        $document = $builder->testPage($context->branch()?->ticket_paper_width ?? 58);

        if (request()->query('formato') === 'escpos') {
            $feed = min(max(request()->integer('avance', EscPosTicketRenderer::DEFAULT_FEED), 0), EscPosTicketRenderer::MAX_FEED);

            return response()->json(['driver' => 'rawbt', 'escpos' => $escPos->base64([$document], $feed)]);
        }

        return $html->render([$document]);
    }
}
