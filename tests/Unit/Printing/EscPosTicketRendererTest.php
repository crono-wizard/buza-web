<?php

use App\Data\TicketBlock;
use App\Data\TicketDocument;
use App\Services\Printing\EscPosTicketRenderer;
use App\Services\Printing\TicketLayout;
use App\Services\Printing\TicketLogo;

/*
 * TIC-06: ESC/POS bytes of a TicketDocument (32/48 columns, CP850, logo, cut)
 * and the fixed-column layout they come from. No database.
 */

function escPosRenderer(bool $withLogo = false): EscPosTicketRenderer
{
    $source = $withLogo ? dirname(__DIR__, 3).'/public/images/logo.jpg' : '/nonexistent/logo.jpg';

    return new EscPosTicketRenderer(new TicketLayout, new TicketLogo($source, sys_get_temp_dir().'/buza-test-ticket-logo.png'));
}

function sampleDocument(int $width = 58, array $blocks = []): TicketDocument
{
    return new TicketDocument('Prueba', $width, $blocks ?: [
        TicketBlock::logo(),
        TicketBlock::center('** REIMPRESIÓN **', true),
        TicketBlock::separator('='),
        TicketBlock::row('Folio: PAD-000123', '14:05', true),
        TicketBlock::text('Atendió: Ana'),
        TicketBlock::text('1. Natural Grande con una nota muy larga que no cabe en una sola línea del ticket'),
        TicketBlock::row('   + Fresa (extra)', '$10.00'),
        TicketBlock::row('Descuento (10 %)', '-$22.00'),
        TicketBlock::row('TOTAL', '$198.00', true),
        TicketBlock::center('¿Ñandú? ¡Sí! É Á Í Ó Ú ü'),
    ]);
}

describe('layout (32 / 48 columns)', function () {
    it('never goes past the columns of the paper', function (int $width, int $columns) {
        $lines = (new TicketLayout)->lines(sampleDocument($width, [
            TicketBlock::text(str_repeat('palabra ', 30)),
            TicketBlock::text(str_repeat('x', 100)),
            TicketBlock::row(str_repeat('Topping larguísimo ', 5), '$1,234.56'),
            TicketBlock::row('Etiqueta', str_repeat('9', 20)),
            TicketBlock::separator(),
            TicketBlock::center('Gracias por tu preferencia. Vuelve pronto.'),
        ]));

        foreach ($lines as $line) {
            expect(mb_strlen($line['text']))->toBeLessThanOrEqual($columns);
        }
        expect(array_column($lines, 'text'))->toContain(str_repeat('-', $columns));
    })->with([[58, 32], [80, 48]]);

    it('pads rows to the exact width with accents counted as one column', function () {
        expect((new TicketLayout)->row('Descuento (10 %) Sanísimos', '-$22.00', 48))
            ->toBe(['Descuento (10 %) Sanísimos'.str_repeat(' ', 48 - 26 - 7).'-$22.00'])
            ->and(mb_strlen((new TicketLayout)->row('Atendió', '$5.00', 32)[0]))->toBe(32);
    });

    it('moves the value below when the label fills the line', function () {
        expect((new TicketLayout)->row(str_repeat('a', 30), '$10.00', 32))
            ->toBe([str_repeat('a', 30), str_repeat(' ', 26).'$10.00']);
    });

    it('wraps words keeping the indentation and cuts longer words', function () {
        expect((new TicketLayout)->wrap('   Nota: sin crema y con mucha fruta por favor', 20))
            ->toBe(['   Nota: sin crema y', '   con mucha fruta', '   por favor'])
            ->and((new TicketLayout)->wrap(str_repeat('z', 40), 32))->toBe([str_repeat('z', 32), str_repeat('z', 8)]);
    });
});

describe('ESC/POS bytes', function () {
    it('initializes, selects CP850 and cuts the paper', function () {
        $bytes = escPosRenderer()->render(sampleDocument());

        expect($bytes)->toStartWith("\x1b@")
            ->toContain("\x1bt\x02")          // ESC t 2: CP850
            ->toContain("\x1bE\x01")          // bold
            ->toContain("\x1ba\x01")          // centered
            ->and(substr_count($bytes, "\x1dV"))->toBe(1);
    });

    it('encodes Spanish characters in CP850, never raw UTF-8', function () {
        $bytes = escPosRenderer()->render(sampleDocument());

        expect($bytes)
            ->toContain("REIMPRESI\xE0N")      // Ó
            ->toContain("Atendi\xA2: Ana")     // ó
            ->toContain("\xA8\xA5and\xA3?")    // ¿Ñandú?
            ->toContain("\xADS\xA1!")          // ¡Sí!
            ->toContain("\x90 \xB5 \xD6 \xE0 \xE9 \x81") // É Á Í Ó Ú ü
            ->not->toContain('Ó')->not->toContain('ó')->not->toContain('Ñ');
    });

    it('right-aligns row values in 32 columns', function () {
        $bytes = escPosRenderer()->render(sampleDocument());

        expect($bytes)->toContain('TOTAL'.str_repeat(' ', 32 - 5 - 7).'$198.00')
            ->toContain('   + Fresa (extra)'.str_repeat(' ', 32 - 18 - 6).'$10.00');
    });

    it('uses 48 columns on 80 mm paper', function () {
        $bytes = escPosRenderer()->render(sampleDocument(80));

        expect($bytes)->toContain(str_repeat('=', 48))->toContain('TOTAL'.str_repeat(' ', 48 - 5 - 7).'$198.00');
    });

    it('prints the logo as a raster image when it is available', function () {
        expect(escPosRenderer(withLogo: true)->render(sampleDocument()))->toContain("\x1dv0")
            ->and(escPosRenderer()->render(sampleDocument()))->not->toContain("\x1dv0");
    });

    it('sends several documents one after the other with a cut each, in base64', function () {
        $renderer = escPosRenderer();
        $documents = [sampleDocument(), sampleDocument(58, [TicketBlock::text('CAJA  PAD-000123')])];
        $bytes = base64_decode($renderer->base64($documents), true);

        expect($bytes)->toBe($renderer->renderMany($documents))
            ->and(substr_count($bytes, "\x1dV"))->toBe(2)
            ->and(strpos($bytes, 'REIMPRESI'))->toBeLessThan(strpos($bytes, 'CAJA  PAD-000123'));
    });

    it('feeds 4 lines before the cut by default (P-48)', function () {
        expect(escPosRenderer()->render(sampleDocument()))->toEndWith("\x1ba\x00\x1bd\x04\x1dVA\x03");
    });

    it('feeds the given lines before the cut (P-48)', function (int $feed, string $tail) {
        expect(escPosRenderer()->render(sampleDocument(), $feed))->toEndWith($tail);
    })->with([
        'none' => [0, "\x1ba\x00\x1dVA\x03"],
        'one line (LF)' => [1, "\x1ba\x00\n\x1dVA\x03"],
        'seven (ESC d 7)' => [7, "\x1ba\x00\x1bd\x07\x1dVA\x03"],
        'maximum' => [EscPosTicketRenderer::MAX_FEED, "\x1ba\x00\x1bd\x0a\x1dVA\x03"],
    ]);

    it('feeds after every document of a payload (P-48)', function () {
        $renderer = escPosRenderer();
        $documents = [sampleDocument(), sampleDocument(58, [TicketBlock::text('CAJA  PAD-000123')])];
        $bytes = base64_decode($renderer->base64($documents, 6), true);

        expect($bytes)->toBe($renderer->renderMany($documents, 6))
            ->and(substr_count($bytes, "\x1bd\x06\x1dV"))->toBe(2)
            ->and(substr_count($bytes, "\x1dV"))->toBe(2);
    });

    it('replaces signs outside the code page', function () {
        expect(TicketBlock::row('Descuento', '−$5.00')->right)->toBe('-$5.00')
            ->and(TicketBlock::text("Natural · Grande\nNota  ")->text)->toBe('Natural - Grande Nota')
            ->and(TicketBlock::text('   CAJA  PAD-000001')->text)->toBe('   CAJA  PAD-000001');
    });
});
