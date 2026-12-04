<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\Sales\VoidSale;
use App\Data\CashReport;
use App\Data\TicketBlock;
use App\Services\Printing\CashReportDocumentBuilder;
use App\Services\Printing\TicketDocumentBuilder;
use App\Services\Settings\Settings;

/*
 * TIC-01..05: content of the customer ticket, reprint, copia de caja and corte.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->pos->branch->update(['address' => 'Av. Pádel 123', 'phone' => '5512345678']);
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->sale = fullSale($this->pos);
    $this->builder = app(TicketDocumentBuilder::class);
});

describe('customer ticket (TIC-01)', function () {
    it('shows the header, lines, totals, payment and legends', function () {
        $text = ticketText($this->builder->customer($this->sale));

        expect($text)
            ->toContain('BUZA')->toContain('Pádel')->toContain('Av. Pádel 123')->toContain('Tel. 5512345678')
            ->toContain('Folio: PAD-000001')->toContain('Atendió: Cajera Ana')
            ->toContain('Fecha: '.$this->sale->sold_at->format('d/m/Y'))
            ->toContain('1. Natural Grande')->toContain('Toppings: Mixto (2 incl.)')
            ->toContain('   . Nuez')->toContain('   . Fresa')
            ->toMatch('/   \+ Fresa \(extra\) +\$10\.00\n/')
            ->toMatch('/   \+ Granola \(extra\) +\$15\.00\n/')
            ->toContain('   Nota: Sin crema')
            ->toMatch('/   Subtotal +\$140\.00\n/')
            ->toContain('2. Natural Grande')->toContain('Toppings: Sin toppings')
            ->toMatch('/\nSubtotal +\$220\.00\n/')
            ->toMatch('/\nDescuento \(10 %\) +-\$22\.00\n/')
            ->toMatch('/\nTOTAL +\$198\.00\n/')
            ->toContain('Pago: Pago mixto')
            ->toMatch('/  Efectivo +\$100\.00\n/')->toMatch('/  Tarjeta +\$98\.00\n/')
            ->toMatch('/  Recibido +\$150\.00\n/')->toMatch('/  Cambio +\$50\.00\n/')
            ->toContain('Gracias por tu preferencia.')->toContain('Vuelve pronto.')
            ->toContain('Este ticket no es un comprobante')->toContain('fiscal')
            ->not->toContain('Amiga')          // the discount reason stays on the copia de caja
            ->not->toContain('REIMPRESIÓN')->not->toContain('ANULADA')->not->toContain('RFC');
    });

    it('starts with the logo', function () {
        expect($this->builder->customer($this->sale)->blocks[0]->type)->toBe(TicketBlock::LOGO);
    });

    it('shows a discount by amount without percentage', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'cash', ['discount_type' => 'amount', 'discount_value' => '5', 'discount_reason' => 'Vecino']);

        expect(ticketText($this->builder->customer($sale)))->toMatch('/\nDescuento +-\$5\.00\n/')->toMatch('/\nTOTAL +\$75\.00\n/')
            ->toContain('Pago: Efectivo')->not->toContain('Tarjeta');
    });

    it('shows only the total without a discount', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'card');

        expect(ticketText($this->builder->customer($sale)))->toMatch('/\nTOTAL +\$80\.00\n/')
            ->not->toContain('Descuento')->not->toMatch('/\nSubtotal /')->toContain('Pago: Tarjeta');
    });

    it('uses the texts and fiscal data from the settings (P-18)', function () {
        $settings = app(Settings::class);
        $settings->put(Settings::TICKET_FOOTER, '¡Vuelve pronto!');
        $settings->put(Settings::TICKET_LEGAL_TEXT, null);
        $settings->put(Settings::TICKET_BUSINESS_NAME, 'Buza Yogurt S.A. de C.V.');
        $settings->put(Settings::TICKET_TAX_ID, 'BYO010101AB1');

        expect(ticketText($this->builder->customer($this->sale)))
            ->toContain('¡Vuelve pronto!')->toContain('Buza Yogurt S.A. de C.V.')->toContain('RFC: BYO010101AB1')
            ->not->toContain('comprobante');
    });

    it('marks a voided sale', function () {
        app(VoidSale::class)->handle($this->pos->staff, $this->sale, 'Error');

        expect(ticketText($this->builder->customer($this->sale->fresh())))->toContain('** ANULADA **');
    });

    it('uses the paper width of the branch', function () {
        $this->pos->branch->update(['ticket_paper_width' => 80]);
        $document = $this->builder->customer($this->sale->fresh());

        expect($document->columns())->toBe(48)
            ->and(ticketText($document))->toMatch('/\nTOTAL {36}\$198\.00\n/')
            ->and(ticketText($document))->toContain('Este ticket no es un comprobante fiscal');
    });
});

describe('reprint (TIC-03)', function () {
    it('says REIMPRESIÓN and keeps the same content, discount included', function () {
        $original = ticketText($this->builder->customer($this->sale));
        $reprint = ticketText($this->builder->customer($this->sale, reprint: true));

        expect($reprint)->toContain('** REIMPRESIÓN **')->toContain('-$22.00')
            ->and(str_replace("** REIMPRESIÓN **\n", '', $reprint))->toBe($original);
    });
});

describe('copia de caja (TIC-02)', function () {
    it('is condensed like the legacy one, without logo', function () {
        $document = $this->builder->cashCopy($this->sale);
        $text = ticketText($document);

        expect(collect($document->blocks)->pluck('type'))->not->toContain(TicketBlock::LOGO)
            ->and($text)
            ->toMatch('/^CAJA  PAD-000001 +\d\d:\d\d\n/')
            ->toContain('2x Grande Natural')
            ->toContain("Toppings: 4\n+Endulzados: 1  +Sanísimos: 1\n")
            ->toContain('Nota: Sin crema')
            ->toContain('Pago: Pago mixto')->toMatch('/  Efectivo +\$100\.00\n/')
            ->toMatch('/\nDescuento \(10 %\) +-\$22\.00\n/')->toContain('Motivo: Amiga')
            ->toMatch('/\nTOTAL +\$198\.00\n/')
            ->toContain('Atendió: Cajera Ana')
            ->not->toContain('comprobante');
    });
});

describe('corte (TIC-05)', function () {
    it('shows the live corte', function () {
        $text = ticketText(app(CashReportDocumentBuilder::class)->build(CashReport::for($this->session)));

        expect($text)->toContain('CORTE DE CAJA')->toContain('Pádel - '.now()->format('d/m/Y'))->toContain('EN CURSO')
            ->toMatch('/\nVentas +1\n/')->toMatch('/\nHelados +2\n/')
            ->toMatch('/\nNeto +\$198\.00\n/')->toMatch('/\nEsperado +\$600\.00\n/')
            ->toContain('Productos')->toContain('Natural x2')->toContain('Descuentos')->toContain('Amiga x1');
    });

    it('marks a closed corte with a later void as AJUSTADO', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session);
        app(VoidSale::class)->handle(adminUser(), $this->sale, 'Error de cobro');

        $text = ticketText(app(CashReportDocumentBuilder::class)->build(CashReport::for($this->session->fresh())));

        expect($text)->toContain('CERRADA - AJUSTADO')->toContain('Cerró: Cajera Ana')->toContain('Original')
            ->toContain('Anuladas')->toContain('PAD-000001 (desp. cierre)');
    });
});

it('builds a test page with accents and the full width (TIC-08)', function (int $width, int $columns) {
    $text = ticketText($this->builder->testPage($width));

    expect($text)->toContain('PÁGINA DE PRUEBA')->toContain('Á É Í Ó Ú Ñ Ü')->toContain('¿Listo? ¡Sí!')
        ->toContain(substr(str_repeat('1234567890', 5), 0, $columns)."\n");
})->with([[58, 32], [80, 48]]);
