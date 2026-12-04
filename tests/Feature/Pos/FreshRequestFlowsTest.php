<?php

use App\Models\Sale;
use App\Services\Branches\BranchContext;

/*
 * Staff flows as in production: every request starts with an empty
 * BranchContext (only the session knows the active branch). Regression of the
 * 404 on {cashSession} and {sale} fixed in bootstrap/app.php (RouteBindingTest).
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
    $this->sale = sell($this->pos, [posLine($this->pos)]);
});

/** Next request as the staff of the branch, with no branch in memory. */
function freshStaffRequest(object $pos)
{
    app()->forgetInstance(BranchContext::class);

    return test()->actingAs($pos->staff)->withSession(['active_branch_id' => $pos->branch->id]);
}

describe('closing the cash session (CAJ-05, HU-13)', function () {
    it('goes to the closed corte with expected, counted, difference and print button', function () {
        $response = freshStaffRequest($this->pos)->post(gestion('/caja/cerrar'), ['counted_cash' => '570'])
            ->assertRedirect(route('pos.cash.show', $this->session))->assertSessionHas('status', 'Caja cerrada. Este es el corte.');

        $page = freshStaffRequest($this->pos)->get($response->headers->get('Location'))->assertOk()
            ->assertSee('Caja cerrada. Este es el corte.')
            ->assertSee('Imprimir corte')
            ->assertSee('data-url="'.route('pos.cash.prints.store', $this->session).'"', false)
            ->assertSee('data-job="cash_report"', false)
            ->assertSeeInOrder(['Efectivo esperado', '$580.00', 'Efectivo contado', '$570.00', 'Diferencia', '-$10.00']);
        expectNoInlineCode($page->getContent());

        freshStaffRequest($this->pos)->get(gestion("/caja/{$this->session->id}/corte"))->assertOk()->assertSee('CERRADA');
    });

    it('shows a difference of zero when the count matches', function () {
        freshStaffRequest($this->pos)->post(gestion('/caja/cerrar'), ['counted_cash' => '580']);

        freshStaffRequest($this->pos)->get(gestion("/caja/{$this->session->id}"))->assertOk()
            ->assertSeeInOrder(['Efectivo contado', '$580.00', 'Diferencia', '$0.00']);
    });

    it('closes without a count and says there was no count', function () {
        freshStaffRequest($this->pos)->post(gestion('/caja/cerrar'), ['counted_cash' => ''])->assertRedirect(route('pos.cash.show', $this->session));

        freshStaffRequest($this->pos)->get(gestion("/caja/{$this->session->id}"))->assertOk()
            ->assertSeeInOrder(['Efectivo esperado', '$580.00', 'Efectivo contado', 'Sin arqueo'])->assertDontSee('Diferencia');
    });
});

describe('voiding with the cash session open (ANU-01, ANU-02)', function () {
    it('shows "Anular venta" in the detail and voids', function () {
        freshStaffRequest($this->pos)->get(gestion("/ventas/{$this->sale->id}"))->assertOk()
            ->assertSee('Anular venta')->assertSee('Reimprimir');

        freshStaffRequest($this->pos)->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => 'Se equivocó de tamaño'])
            ->assertRedirect(route('pos.sales.show', $this->sale))->assertSessionHas('status', 'Venta PAD-000001 anulada.');

        expect(Sale::acrossBranches()->find($this->sale->id)->isVoided())->toBeTrue();
        freshStaffRequest($this->pos)->get(gestion("/ventas/{$this->sale->id}"))->assertOk()
            ->assertSee('Anulada por Cajera Ana')->assertDontSee('Anular venta');
    });

    it('lists the sale and reprints it', function () {
        freshStaffRequest($this->pos)->get(gestion('/ventas'))->assertOk()->assertSee('PAD-000001');

        freshStaffRequest($this->pos)->postJson(gestion("/ventas/{$this->sale->id}/impresiones"), ['job' => 'reprint', 'driver' => 'browser'])->assertOk();
        freshStaffRequest($this->pos)->get(gestion("/ventas/{$this->sale->id}/ticket"))->assertOk()->assertSee('REIMPRESIÓN');
    });

    it('hides "Anular venta" once the cash session is closed', function () {
        freshStaffRequest($this->pos)->post(gestion('/caja/cerrar'));

        freshStaffRequest($this->pos)->get(gestion("/ventas/{$this->sale->id}"))->assertOk()
            ->assertSee('solo un admin puede anularla')->assertDontSee('Anular venta');
        freshStaffRequest($this->pos)->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => 'X'])->assertForbidden();
    });
});
