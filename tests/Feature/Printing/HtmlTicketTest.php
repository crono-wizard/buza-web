<?php

use App\Models\PrintLog;
use App\Services\Printing\TicketDocumentBuilder;
use Illuminate\Support\Str;

/*
 * TIC-06: HTML pages of the ticket, copia de caja, reprint and corte. No
 * JavaScript, no inline styles, paper width of the branch, framable only by
 * the same origin (browser driver), and the same text as the ESC/POS output.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->sale = fullSale($this->pos);
    $this->actingAs($this->pos->staff);
});

/** Visible text of the <body>, whitespace collapsed (row cells separated by a space). */
function htmlTicketText(string $html): string
{
    $body = str_replace('</span><span>', ' ', Str::between($html, '<body>', '</body>'));

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5)));
}

it('renders each document type of a sale', function (?string $tipo, string $expected, string $missing) {
    $query = $tipo === null ? '' : "?tipo={$tipo}";
    $response = $this->get(gestion("/ventas/{$this->sale->id}/ticket{$query}"))->assertOk();

    expect(htmlTicketText($response->getContent()))->toContain($expected)->not->toContain($missing);
})->with([
    'cliente' => ['cliente', 'Atendió: Cajera Ana', 'REIMPRESIÓN'],
    'caja' => ['caja', 'CAJA PAD-000001', 'Este ticket no es un comprobante fiscal'],
    'reimpresión' => ['reimpresion', '** REIMPRESIÓN **', 'CAJA PAD'],
    'default' => [null, '** REIMPRESIÓN **', 'CAJA PAD'],
    'unknown' => ['corte', '** REIMPRESIÓN **', 'CORTE DE CAJA'],
]);

it('has no JavaScript nor inline styles and prints 58 mm by default', function () {
    $html = $this->get(gestion("/ventas/{$this->sale->id}/ticket?tipo=cliente"))->getContent();

    expectNoInlineCode($html);
    expect($html)->not->toContain('<script')->toContain('class="ticket ticket--58"')
        ->toContain('class="ticket__logo"')->not->toContain('ticket--80');
});

it('uses 80 mm when the branch has it', function () {
    $this->pos->branch->update(['ticket_paper_width' => 80]);

    expect($this->get(gestion("/ventas/{$this->sale->id}/ticket"))->getContent())->toContain('class="ticket ticket--80"');
});

it('can be framed only by the same origin, unlike other pages', function () {
    $csp = $this->get(gestion("/ventas/{$this->sale->id}/ticket"))->assertHeader('X-Frame-Options', 'SAMEORIGIN')->headers->get('Content-Security-Policy');
    expect($csp)->toContain("frame-ancestors 'self'")->not->toContain("frame-ancestors 'none'");

    $csp = $this->get(gestion("/ventas/{$this->sale->id}"))->assertHeader('X-Frame-Options', 'DENY')->headers->get('Content-Security-Policy');
    expect($csp)->toContain("frame-ancestors 'none'");
});

it('has the same text as the ESC/POS layout of the same document', function (string $tipo, string $method) {
    $html = $this->get(gestion("/ventas/{$this->sale->id}/ticket?tipo={$tipo}"))->getContent();
    $document = app(TicketDocumentBuilder::class)->{$method}($this->sale->fresh());

    expect(htmlTicketText($html))->toBe(trim(preg_replace('/\s+/u', ' ', ticketText($document))));
})->with([['cliente', 'customer'], ['caja', 'cashCopy']]);

it('renders the corte', function () {
    $response = $this->get(gestion("/caja/{$this->session->id}/corte"))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    expect(htmlTicketText($response->getContent()))->toContain('CORTE DE CAJA')->toContain('EN CURSO')->toContain('Esperado $600.00');
    expectNoInlineCode($response->getContent());
});

it('does not record anything when the page is only viewed', function () {
    $this->get(gestion("/ventas/{$this->sale->id}/ticket"));
    $this->get(gestion("/caja/{$this->session->id}/corte"));

    expect(PrintLog::count())->toBe(0);
});
