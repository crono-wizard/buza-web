<?php

use App\Services\Printing\TicketDocumentBuilder;
use App\Services\Settings\Settings;

/*
 * TIC-01, P-18: ticket texts and fiscal data in Administración.
 */

beforeEach(function () {
    $this->admin = adminUser();
});

it('shows the defaults', function () {
    $response = $this->actingAs($this->admin)->get(gestion('/admin/ajustes/ticket'))->assertOk()
        ->assertSee('Ajustes del ticket')
        ->assertSee('value="Este ticket no es un comprobante fiscal"', false)
        ->assertSee('value="Gracias por tu preferencia. Vuelve pronto."', false);
    expectNoInlineCode($response->getContent());
});

it('saves the texts and the ticket uses them', function () {
    $this->actingAs($this->admin)->put(gestion('/admin/ajustes/ticket'), [
        'footer' => ' ¡Gracias! ',
        'legal_text' => '',
        'business_name' => 'Buza Yogurt S.A. de C.V.',
        'tax_id' => 'byo010101ab1',
    ])->assertRedirect(route('admin.settings.ticket.edit'))->assertSessionHas('status', 'Ajustes del ticket guardados.');

    expect(app(Settings::class)->ticket())->toBe([
        Settings::TICKET_FOOTER => '¡Gracias!',
        Settings::TICKET_LEGAL_TEXT => null,
        Settings::TICKET_BUSINESS_NAME => 'Buza Yogurt S.A. de C.V.',
        Settings::TICKET_TAX_ID => 'BYO010101AB1',
    ]);

    $pos = posSetup();
    openCash($pos->staff, $pos->branch);
    expect(ticketText(app(TicketDocumentBuilder::class)->customer(sell($pos, [posLine($pos)]))))
        ->toContain('¡Gracias!')->toContain('RFC: BYO010101AB1')->not->toContain('comprobante');
});

it('validates', function (array $data, string $field) {
    $this->actingAs($this->admin)->put(gestion('/admin/ajustes/ticket'), $data)->assertSessionHasErrors($field);
})->with([
    'bad RFC' => [['tax_id' => 'ABC123'], 'tax_id'],
    'long footer' => [['footer' => str_repeat('a', 121)], 'footer'],
]);

it('keeps staff out', function () {
    $pos = posSetup();

    $this->actingAs($pos->staff)->get(gestion('/admin/ajustes/ticket'))->assertForbidden();
    $this->put(gestion('/admin/ajustes/ticket'), ['footer' => 'x'])->assertForbidden();
});

it('links both settings pages', function () {
    $this->actingAs($this->admin)->get(gestion('/admin/ajustes/pos'))->assertSee(route('admin.settings.ticket.edit'));
});
