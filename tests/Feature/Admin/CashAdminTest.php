<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\Sales\VoidSale;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use App\Services\Reports\SalesReport;
use App\Services\Settings\Settings;

/*
 * Administración: cajas (CAJ-03, CAJ-08, REP-04), ventas (ANU-02), ajustes (POS-05), panel (REP-01, REP-02).
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
    $this->sale = sell($this->pos, [posLine($this->pos)]);
    sell($this->pos, [posLine($this->pos, 'sweet')], 'card');

    $this->other = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
    $this->otherStaff = User::factory()->forBranches($this->other)->create();
    openCash($this->otherStaff, $this->other, '100');
    $this->otherSale = sell((object) [...(array) $this->pos, 'branch' => $this->other, 'staff' => $this->otherStaff], [posLine($this->pos, 'healthy')]);

    app(BranchContext::class)->hydrate(null);
    $this->admin = adminUser();
});

describe('dashboard (REP-01, REP-02)', function () {
    it('shows revenue per day and the metrics of all branches', function () {
        $response = $this->actingAs($this->admin)->get(gestion('/'))->assertOk()
            ->assertSee('Ingresos')->assertSee('$300.00')->assertSee('Ticket promedio')->assertSee('$100.00');
        expectNoInlineCode($response->getContent());
    });

    it('filters by branch', function () {
        $this->actingAs($this->admin)->get(gestion('/?branch_id='.$this->other->id))->assertOk()
            ->assertSee('$115.00')->assertDontSee('$300.00');
    });

    it('does not add voided sales', function () {
        app(VoidSale::class)->handle($this->admin, $this->sale, 'Error');

        $this->actingAs($this->admin)->get(gestion('/?branch_id='.$this->pos->branch->id))->assertSee('$105.00')->assertDontSee('$185.00');
    });

    it('validates the range', function () {
        $this->actingAs($this->admin)->get(gestion('/?from=2026-12-10&to=2026-12-01'))->assertSessionHasErrors('to');
        $this->actingAs($this->admin)->get(gestion('/?from=2024-01-01&to=2026-12-01'))->assertSessionHasErrors('to');
    });

    it('computes the report', function () {
        $report = app(SalesReport::class)->build(now()->toImmutable()->startOfDay(), now()->toImmutable()->startOfDay());

        expect($report['metrics']['net']->toDecimal())->toBe('300.00')
            ->and($report['metrics']['sales'])->toBe(3)
            ->and($report['metrics']['card']->toDecimal())->toBe('105.00')
            ->and($report['metrics']['cash']->toDecimal())->toBe('195.00')
            ->and($report['days'])->toHaveCount(1)
            ->and($report['days'][0]['total']->toDecimal())->toBe('300.00');
    });
});

describe('cash sessions', function () {
    it('lists the sessions of every branch', function () {
        $this->actingAs($this->admin)->get(gestion('/admin/cajas'))->assertOk()->assertSee('Pádel')->assertSee('Reforma');
    });

    it('shows a session of any branch', function () {
        $response = $this->actingAs($this->admin)->get(gestion("/admin/cajas/{$this->session->id}"))->assertOk()->assertSee('En curso');
        expectNoInlineCode($response->getContent());
        $this->get(gestion("/admin/cajas/{$this->session->id}/corte"))->assertOk()->assertSee('CORTE DE CAJA');
    });

    it('reopens today\'s closed session keeping the replaced closing (HU-14)', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session, Money::of('685'));

        $this->actingAs($this->admin)->get(gestion("/admin/cajas/{$this->session->id}"))->assertSee('Reabrir caja');
        $this->post(gestion("/admin/cajas/{$this->session->id}/reabrir"))
            ->assertRedirect(route('admin.cash-sessions.show', $this->session))->assertSessionHas('status');

        expect($this->session->fresh()->isOpen())->toBeTrue()
            ->and(CashSessionAdjustment::sole()->net_total)->toBe('185.00');
        $this->get(gestion("/admin/cajas/{$this->session->id}"))->assertSee('Cierres reemplazados por reapertura');
    });

    it('does not offer reopening an open session', function () {
        $this->actingAs($this->admin)->get(gestion("/admin/cajas/{$this->session->id}"))->assertDontSee('Reabrir caja');
        $this->post(gestion("/admin/cajas/{$this->session->id}/reabrir"))->assertSessionHasErrors('session');
    });

    it('keeps staff out', function (string $method, string $path) {
        $this->actingAs($this->pos->staff)->call($method, gestion(str_replace('{id}', $this->session->id, $path)))->assertForbidden();
    })->with([['GET', '/admin/cajas'], ['GET', '/admin/cajas/{id}'], ['POST', '/admin/cajas/{id}/reabrir'], ['GET', '/admin/ventas'], ['GET', '/admin/ajustes/pos']]);
});

describe('sales', function () {
    it('lists sales of every branch', function () {
        $this->actingAs($this->admin)->get(gestion('/admin/ventas'))->assertOk()->assertSee('PAD-000001')->assertSee('REF-000001');
    });

    it('voids after the closing and marks the corte as Ajustado (ANU-02, CAJ-11)', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session);

        $this->actingAs($this->admin)->get(gestion("/admin/ventas/{$this->sale->id}"))->assertOk()->assertSee('ya se cerró');
        $this->post(gestion("/admin/ventas/{$this->sale->id}/anular"), ['void_reason' => 'Cobro doble'])
            ->assertRedirect(route('admin.sales.show', $this->sale));

        expect(CashSession::acrossBranches()->find($this->session->id)->net_total)->toBe('185.00');
        $this->get(gestion("/admin/cajas/{$this->session->id}"))->assertOk()
            ->assertSee('Ajustado')->assertSee('Anulada después del cierre')->assertSee('Anulación después del cierre');
        $this->get(gestion("/admin/ventas/{$this->sale->id}/ticket"))->assertOk()->assertSee('ANULADA');
    });
});

describe('POS settings (POS-05)', function () {
    it('sets and clears the staff discount cap', function () {
        $this->actingAs($this->admin)->get(gestion('/admin/ajustes/pos'))->assertOk();

        $this->put(gestion('/admin/ajustes/pos'), ['discount_max_percent' => '15'])->assertRedirect(route('admin.settings.pos.edit'));
        expect(app(Settings::class)->discountMaxPercent())->toBe(15);

        $this->put(gestion('/admin/ajustes/pos'), ['discount_max_percent' => '']);
        expect(app(Settings::class)->discountMaxPercent())->toBeNull();
    });

    it('validates the cap', function (string $value) {
        $this->actingAs($this->admin)->put(gestion('/admin/ajustes/pos'), ['discount_max_percent' => $value])->assertSessionHasErrors('discount_max_percent');
    })->with(['101', '-1', 'diez', '10.5']);
});
