<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Settings\Settings;

/*
 * POS-01..11, CAJ-01..10, ANU-01..02 through HTTP, in Venta mode.
 */

beforeEach(function () {
    $this->pos = posSetup();
});

function salePayload(object $pos, array $overrides = []): array
{
    return [
        'idempotency_key' => (string) Str::uuid(),
        'lines' => [posLine($pos, 'sweet', [$pos->sweet], [[$pos->both, 'sweet']], 'Poca crema')],
        'discount_type' => 'none',
        'payment_method' => 'cash',
        ...$overrides,
    ];
}

function postSale(array $payload)
{
    return test()->postJson(gestion('/ventas'), $payload);
}

describe('POS screen (POS-01)', function () {
    it('asks to open the cash session first', function () {
        $this->actingAs($this->pos->staff)->get(gestion('/'))
            ->assertOk()->assertSee('Abrir caja · Pádel')->assertSee('Fondo inicial');
    });

    it('opens the session and shows the POS', function () {
        $this->actingAs($this->pos->staff)->post(gestion('/caja/abrir'), ['opening_float' => '500'])
            ->assertRedirect(route('gestion.home'))->assertSessionHas('status', 'Caja abierta.');

        $response = $this->get(gestion('/'))->assertOk()->assertSee('id="pos-data"', false)->assertSee('Cancelar orden');
        expectNoInlineCode($response->getContent());

        $data = json_decode(Str::between($response->getContent(), '<script type="application/json" id="pos-data">', '</script>'), true);
        expect($data['nextFolio'])->toBe('PAD-000001')
            ->and($data['sizes'][0]['prices']['sweet'])->toBe(['price' => '105.00', 'included' => 3])
            ->and(collect($data['toppings'])->pluck('name')->all())->toContain('Fresa')
            ->and($data['discountCap'])->toBeNull()
            ->and($data['idempotencyKey'])->toBeString();
    });

    it('requires an opening float (CAJ-01)', function (?string $value) {
        $this->actingAs($this->pos->staff)->post(gestion('/caja/abrir'), ['opening_float' => $value])->assertSessionHasErrors('opening_float');

        expect(CashSession::acrossBranches()->count())->toBe(0);
    })->with([null, '', '-5', 'abc', '10.555']);

    it('accepts a float of 0', function () {
        $this->actingAs($this->pos->staff)->post(gestion('/caja/abrir'), ['opening_float' => '0'])->assertSessionHasNoErrors();
    });

    it('blocks the POS with a session of a previous day (CAJ-09)', function () {
        openCash($this->pos->staff, $this->pos->branch)->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        $this->actingAs($this->pos->staff)->get(gestion('/'))->assertOk()->assertSee('Hay una caja abierta del')->assertDontSee('id="pos-data"', false);
    });

    it('says when today\'s session is closed', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, openCash($this->pos->staff, $this->pos->branch));

        $this->actingAs($this->pos->staff)->get(gestion('/'))->assertOk()->assertSee('La caja de hoy ya se cerró');
        $this->post(gestion('/caja/abrir'), ['opening_float' => '0'])->assertSessionHasErrors(['opening_float' => 'La caja de hoy ya se cerró; solo un admin puede reabrirla.']);
    });

    it('gives the staff the discount cap', function () {
        app(Settings::class)->put('pos.discount_max_percent', 15);
        openCash($this->pos->staff, $this->pos->branch);

        $content = $this->actingAs($this->pos->staff)->get(gestion('/'))->getContent();
        expect(json_decode(Str::between($content, 'id="pos-data">', '</script>'), true)['discountCap'])->toBe(15);
    });

    it('lets an admin in Venta use the open session (POS-11)', function () {
        openCash($this->pos->staff, $this->pos->branch);

        $this->actingAs(adminUser())->withSession(['active_branch_id' => $this->pos->branch->id])
            ->get(gestion('/'))->assertOk()->assertSee('id="pos-data"', false);
    });
});

describe('selling (POS-07, POS-09)', function () {
    beforeEach(function () {
        $this->session = openCash($this->pos->staff, $this->pos->branch);
        $this->actingAs($this->pos->staff);
    });

    it('stores the sale and answers with the folio and the ticket', function () {
        $response = postSale(salePayload($this->pos, ['cash_received' => '200']))->assertCreated();

        $sale = Sale::sole();
        $response->assertJson([
            'folio' => 'PAD-000001',
            'total' => '115.00',
            'change' => '85.00',
            'ticketUrl' => route('pos.sales.ticket', $sale),
            'nextFolio' => 'PAD-000002',
        ]);
        expect($response->json('nextKey'))->not->toBe($sale->idempotency_key)
            ->and($sale->user_id)->toBe($this->pos->staff->id)
            ->and($sale->branch_id)->toBe($this->pos->branch->id);
    });

    it('ignores amounts and branch sent by the client', function () {
        $other = Branch::factory()->create();

        postSale(salePayload($this->pos, ['total' => '1.00', 'subtotal' => '1.00', 'branch_id' => $other->id, 'folio' => 'X-1', 'user_id' => adminUser()->id]))
            ->assertCreated();

        expect(Sale::sole()->only(['total', 'branch_id', 'folio', 'user_id']))
            ->toBe(['total' => '115.00', 'branch_id' => $this->pos->branch->id, 'folio' => 'PAD-000001', 'user_id' => $this->pos->staff->id]);
    });

    it('does not create a second sale on a double submit (POS-09)', function () {
        $payload = salePayload($this->pos);

        $first = postSale($payload)->assertCreated();
        $second = postSale($payload)->assertOk();

        expect($second->json('folio'))->toBe($first->json('folio'))
            ->and(Sale::count())->toBe(1);
    });

    it('validates the request', function (array $overrides, string $field) {
        postSale(salePayload($this->pos, $overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(Sale::count())->toBe(0);
    })->with([
        'no key' => [['idempotency_key' => null], 'idempotency_key'],
        'bad key' => [['idempotency_key' => 'abc'], 'idempotency_key'],
        'no lines' => [['lines' => []], 'lines'],
        'bad method' => [['payment_method' => 'cheque'], 'payment_method'],
        'discount without value' => [['discount_type' => 'percent'], 'discount_value'],
        'discount without reason' => [['discount_type' => 'percent', 'discount_value' => '10'], 'discount_reason'],
        'mixed not adding up' => [['payment_method' => 'mixed', 'cash_amount' => '100', 'card_amount' => '10'], 'cash_amount'],
        'too many included' => [['lines' => [['product_id' => 1, 'size_id' => 1, 'topping_mode' => 'sweet', 'included' => range(1, 11), 'extras' => []]]], 'lines.0.included'],
        'missing included list' => [['lines' => [['product_id' => 1, 'size_id' => 1, 'topping_mode' => 'none', 'extras' => []]]], 'lines.0.included'],
    ]);

    it('reports catalog errors per line', function () {
        $pos = $this->pos;

        postSale(salePayload($pos, ['lines' => [posLine($pos, 'healthy', [$pos->sweet])]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lines.0.included' => 'Un topping elegido no está disponible para esta modalidad.']);
    });

    it('rejects a staff discount above the cap', function () {
        app(Settings::class)->put('pos.discount_max_percent', 10);

        postSale(salePayload($this->pos, ['discount_type' => 'percent', 'discount_value' => '20', 'discount_reason' => 'Amiga']))
            ->assertUnprocessable()->assertJsonValidationErrors('discount_value');
    });

    it('refuses to sell without an open session', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session);

        postSale(salePayload($this->pos))->assertUnprocessable()->assertJsonValidationErrors('session');
    });

    it('needs the CSRF token outside the tests', function () {
        // The JSON endpoint is a normal web route: VerifyCsrfToken applies (skipped while running tests).
        expect(collect(app('router')->getRoutes()->getByName('pos.sales.store')->gatherMiddleware()))->toContain('web');
    });
});

describe('sales and voids (ANU-01, ANU-02)', function () {
    beforeEach(function () {
        $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
        $this->sale = sell($this->pos, [posLine($this->pos, 'sweet', [$this->pos->sweet])], 'mixed', ['cash_amount' => '50', 'card_amount' => '55', 'cash_received' => '100']);
        $this->actingAs($this->pos->staff);
    });

    it('lists the sales of the open session and shows one', function () {
        $this->get(gestion('/ventas'))->assertOk()->assertSee('PAD-000001')->assertSee('$105.00');

        $response = $this->get(gestion("/ventas/{$this->sale->id}"))->assertOk()
            ->assertSee('Natural Grande · Endulzados')->assertSee('Incluidos: Nuez')->assertSee('Pago mixto')
            ->assertSee('$50.00 / $55.00')->assertSee('Anular venta');
        expectNoInlineCode($response->getContent());
    });

    it('shows a printable ticket', function () {
        $response = $this->get(gestion("/ventas/{$this->sale->id}/ticket"))->assertOk()
            ->assertSee('PAD-000001')->assertSee('Cajera Ana')->assertSee('Este ticket no es un comprobante fiscal')
            ->assertSee('<span>  Cambio</span><span>$50.00</span>', false)->assertSee('ticket--58', false);
        expectNoInlineCode($response->getContent());
    });

    it('voids with a reason', function () {
        $this->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => ''])->assertSessionHasErrors('void_reason');

        $this->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => 'Se equivocó de tamaño'])
            ->assertRedirect(route('pos.sales.show', $this->sale))->assertSessionHas('status', 'Venta PAD-000001 anulada.');

        expect($this->sale->fresh()->isVoided())->toBeTrue();
        $this->get(gestion("/ventas/{$this->sale->id}"))->assertSee('Anulada por Cajera Ana')->assertDontSee('Anular venta');
    });

    it('refuses staff voids after the closing (HU-15 CA2)', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session);

        $this->get(gestion("/ventas/{$this->sale->id}"))->assertSee('solo un admin puede anularla')->assertDontSee('Anular venta');
        $this->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => 'X'])->assertForbidden();
        expect($this->sale->fresh()->isVoided())->toBeFalse();
    });
});

describe('cash screens (CAJ-04, CAJ-05, CAJ-08, CAJ-10)', function () {
    beforeEach(function () {
        $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
        sell($this->pos, [posLine($this->pos)], 'cash', ['discount_type' => 'amount', 'discount_value' => '5', 'discount_reason' => 'Vecino']);
        $this->actingAs($this->pos->staff);
    });

    it('shows the live corte', function () {
        $response = $this->get(gestion('/caja'))->assertOk()
            ->assertSee('Caja en curso')->assertSee('En curso')->assertSee('$575.00')->assertSee('Vecino')->assertSee('Cerrar caja');
        expectNoInlineCode($response->getContent());
    });

    it('hides cash movements from staff without the permission (HU-12 CA1)', function () {
        $this->get(gestion('/caja'))->assertDontSee('Retiro o gasto');
        $this->post(gestion('/caja/movimientos'), ['type' => 'withdrawal', 'amount' => '100', 'reason' => 'Banco'])->assertForbidden();
    });

    it('records a movement with the permission (HU-12 CA2)', function () {
        $this->pos->staff->forceFill(['can_record_cash_movements' => true])->save();

        $this->get(gestion('/caja'))->assertSee('Retiro o gasto');
        $this->post(gestion('/caja/movimientos'), ['type' => 'withdrawal', 'amount' => '100', 'reason' => 'Banco'])
            ->assertRedirect(route('pos.cash.current'))->assertSessionHas('status', 'Retiro de $100.00 registrado.');
        $this->get(gestion('/caja'))->assertSee('$475.00')->assertSee('Banco');
    });

    it('validates movements', function (array $data, string $field) {
        $this->pos->staff->forceFill(['can_record_cash_movements' => true])->save();

        $this->post(gestion('/caja/movimientos'), [...['type' => 'expense', 'amount' => '10', 'reason' => 'Hielo'], ...$data])->assertSessionHasErrors($field);
    })->with([[['type' => 'loan'], 'type'], [['amount' => '0'], 'amount'], [['amount' => 'diez'], 'amount'], [['reason' => ''], 'reason']]);

    it('closes with an optional count and shows the corte (HU-13)', function () {
        $this->post(gestion('/caja/cerrar'), ['counted_cash' => '570'])
            ->assertRedirect(route('pos.cash.show', $this->session))->assertSessionHas('status');

        $response = $this->get(gestion("/caja/{$this->session->id}"))->assertOk()
            ->assertSee('Cerrada')->assertSee('$570.00')->assertSee('-$5.00')->assertSee('Imprimir');
        expectNoInlineCode($response->getContent());

        $this->get(gestion("/caja/{$this->session->id}/corte"))->assertOk()->assertSee('CORTE DE CAJA')->assertSee('Esperado');
        $this->get(gestion('/caja/historial'))->assertOk()->assertSee(now()->format('d/m/Y'));
    });

    it('closes without a count', function () {
        $this->post(gestion('/caja/cerrar'), ['counted_cash' => ''])->assertSessionHasNoErrors();

        expect($this->session->fresh()->counted_cash)->toBeNull();
    });

    it('shows a stale session so it can be closed (CAJ-09)', function () {
        $this->session->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        $this->get(gestion('/caja'))->assertOk()->assertSee('Ciérrala para volver a vender');
        $this->post(gestion('/caja/cerrar'))->assertSessionHasNoErrors();
    });
});

describe('branch isolation (RNF-13)', function () {
    beforeEach(function () {
        openCash($this->pos->staff, $this->pos->branch);
        $this->sale = sell($this->pos, [posLine($this->pos)]);
        $this->session = $this->sale->cashSession;

        $this->other = Branch::factory()->create(['code' => 'REF']);
        $this->otherStaff = User::factory()->forBranches($this->other)->create();
        app(BranchContext::class)->hydrate(null);
    });

    it('hides sales and sessions of another branch', function (string $path) {
        $this->actingAs($this->otherStaff)->get(gestion(str_replace(['{sale}', '{session}'], [$this->sale->id, $this->session->id], $path)))->assertNotFound();
    })->with(['/ventas/{sale}', '/ventas/{sale}/ticket', '/caja/{session}', '/caja/{session}/corte']);

    it('cannot void a sale of another branch', function () {
        $this->actingAs($this->otherStaff)->post(gestion("/ventas/{$this->sale->id}/anular"), ['void_reason' => 'X'])->assertNotFound();

        expect($this->sale->fresh()->isVoided())->toBeFalse();
    });

    it('lists only the cortes of the active branch', function () {
        openCash($this->otherStaff, $this->other);

        $this->actingAs($this->otherStaff)->get(gestion('/caja/historial'))->assertOk();
        expect(CashSession::count())->toBe(1)
            ->and(CashSession::sole()->branch_id)->toBe($this->other->id);
    });

    it('sells in the active branch with its own folios', function () {
        openCash($this->otherStaff, $this->other);
        app(BranchContext::class)->hydrate(null);

        $this->actingAs($this->otherStaff)->postJson(gestion('/ventas'), salePayload($this->pos))->assertCreated()->assertJson(['folio' => 'REF-000001']);
    });

    it('keeps the admin in Administración out of the POS routes', function () {
        // branch.active runs first: without a branch it sends to choose one.
        $this->actingAs(adminUser())->get(gestion('/ventas'))->assertRedirect(route('branch.select'));
        $this->postJson(gestion('/ventas'), salePayload($this->pos))->assertRedirect(route('branch.select'));
        expect(Sale::acrossBranches()->count())->toBe(1);
    });
});
