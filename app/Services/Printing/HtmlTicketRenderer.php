<?php

namespace App\Services\Printing;

use App\Data\TicketDocument;
use Illuminate\Http\Response;

/**
 * TicketDocument → printable HTML page (TIC-06): width of the branch paper,
 * margins 0, no JavaScript nor inline styles. Framable only by the same origin,
 * for the browser driver's hidden iframe (docs/arquitectura.md §8.2).
 */
class HtmlTicketRenderer
{
    /**
     * @param  list<TicketDocument>  $documents
     */
    public function render(array $documents): Response
    {
        return response()
            ->view('tickets.document', ['documents' => $documents, 'title' => $documents[0]->title])
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }
}
