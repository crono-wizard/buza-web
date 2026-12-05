<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\Sales\VoidSale;
use App\Services\Pricing\Money;
use App\Services\Reports\CashSessionsReport;
use App\Services\Reports\DiscountReport;
use App\Services\Reports\ProductMixReport;
use App\Services\Reports\SalesReport;

/*
 * REP-01..05: figures against known sales (reportSales()), by branch or all,
 * by period, never counting voided sales.
 */

beforeEach(function () {
    $this->sales = reportSales();
    $this->admin = adminUser(['name' => 'Dueña']);
    $this->today = now()->toImmutable()->startOfDay();
    $this->pad = $this->sales->pos->branch->id;
});

/** Money values as decimal strings, to compare report rows. */
function reportRows(array $rows): array
{
    return array_map(fn (array $row) => array_map(fn ($value) => $value instanceof Money ? $value->toDecimal() : $value, $row), $rows);
}

describe('panel (REP-01, REP-02)', function () {
    it('counts orders and ice creams apart, with averages per order and per ice cream', function () {
        $pad = app(SalesReport::class)->build($this->today, $this->today, $this->pad)['metrics'];
        $all = app(SalesReport::class)->build($this->today, $this->today)['metrics'];

        expect([$pad['sales'], $pad['items'], $pad['gross']->toDecimal(), $pad['discounts']->toDecimal(), $pad['net']->toDecimal()])
            ->toBe([3, 4, '405.00', '10.00', '395.00'])
            ->and([$pad['average']->toDecimal(), $pad['average_item']->toDecimal()])->toBe(['131.67', '98.75'])
            ->and([$pad['cash']->toDecimal(), $pad['card']->toDecimal(), $pad['extras']->toDecimal()])->toBe(['280.00', '115.00', '25.00'])
            ->and([$all['sales'], $all['items'], $all['net']->toDecimal(), $all['average']->toDecimal(), $all['average_item']->toDecimal()])
            ->toBe([4, 5, '505.00', '126.25', '101.00']);
    });

    it('shows the metrics on the admin panel', function () {
        $this->actingAs($this->admin)->get(gestion('/?branch_id='.$this->pad))->assertOk()
            ->assertSee('Órdenes')->assertSee('Promedio por helado')->assertSee('$98.75')->assertSee('$131.67');
    });
});

describe('products and toppings (REP-03)', function () {
    it('distributes ice creams by product, size and mode, without voided sales', function () {
        $report = app(ProductMixReport::class)->build($this->today, $this->today);

        expect($report['items'])->toBe(5)
            ->and(array_map(fn ($row) => [$row['name'], $row['count'], $row['percent']], $report['products']))->toBe([['Natural', 4, 80], ['Chocolate', 1, 20]])
            ->and($report['products'][0]['total']->toDecimal())->toBe('395.00')
            ->and(reportRows($report['sizes']))->toBe([['name' => 'Grande', 'count' => 5, 'percent' => 100, 'total' => '505.00']])
            ->and(array_map(fn ($row) => [$row['name'], $row['count']], $report['modes']))
            ->toBe([['Sin toppings', 2], ['Sanísimos', 1], ['Mixto', 1], ['Endulzados', 1]])
            ->and($report['modes'][3]['total']->toDecimal())->toBe('115.00');
    });

    it('ranks the toppings and breaks them down by category', function () {
        $report = app(ProductMixReport::class)->build($this->today, $this->today);

        expect(reportRows($report['toppings']))->toBe([
            ['name' => 'Granola', 'included' => 2, 'extra' => 1, 'standalone' => 0, 'total' => 3, 'extras_total' => '15.00', 'standalone_total' => '0.00'],
            ['name' => 'Nuez', 'included' => 2, 'extra' => 1, 'standalone' => 0, 'total' => 3, 'extras_total' => '10.00', 'standalone_total' => '0.00'],
            ['name' => 'Fresa', 'included' => 2, 'extra' => 0, 'standalone' => 0, 'total' => 2, 'extras_total' => '0.00', 'standalone_total' => '0.00'],
        ])->and(reportRows($report['categories']))->toBe([
            ['name' => 'Endulzados', 'included' => 3, 'extra' => 1, 'standalone' => 0, 'total' => 4, 'extras_total' => '10.00', 'standalone_total' => '0.00'],
            ['name' => 'Sanísimos', 'included' => 3, 'extra' => 1, 'standalone' => 0, 'total' => 4, 'extras_total' => '15.00', 'standalone_total' => '0.00'],
        ]);
    });

    it('filters by branch and period', function () {
        $ref = app(ProductMixReport::class)->build($this->today, $this->today, $this->sales->ref->id);
        $yesterday = app(ProductMixReport::class)->build($this->today->subDay(), $this->today->subDay());

        expect($ref['items'])->toBe(1)
            ->and(array_column($ref['toppings'], 'name'))->toBe(['Granola', 'Nuez'])
            ->and($yesterday['items'])->toBe(0)
            ->and($yesterday['toppings'])->toBe([]);
    });

    it('shows the report on a phone-friendly page without inline code', function () {
        $response = $this->actingAs($this->admin)->get(gestion('/admin/reportes/productos'))->assertOk()
            ->assertSee('Por producto')->assertSee('Chocolate')->assertSee('Por categoría de topping')->assertSee('Sanísimos')
            ->assertSee('Top de toppings')->assertSee('Granola')->assertSee('<meter', false);

        expectNoInlineCode($response->getContent());
    });
});

describe('discounts and voids (REP-05)', function () {
    it('adds the discounts by user and by reason, without voided sales', function () {
        $report = app(DiscountReport::class)->build($this->today, $this->today);

        expect([$report['discounts']['count'], $report['discounts']['total']->toDecimal()])->toBe([2, '15.00'])
            ->and(reportRows($report['byUser']))->toBe([['name' => 'Cajera Ana', 'count' => 1, 'total' => '10.00'], ['name' => 'Cajero Luis', 'count' => 1, 'total' => '5.00']])
            ->and(reportRows($report['byReason']))->toBe([['type' => 'Monto', 'reason' => 'Cumpleaños', 'count' => 2, 'total' => '15.00']]);
    });

    it('lists voids by who voided them and how many were after the closing', function () {
        app(CloseCashSession::class)->handle($this->sales->pos->staff, $this->sales->padSession, Money::of('780'));
        app(VoidSale::class)->handle($this->admin, $this->sales->a, 'Cobro doble');

        $report = app(DiscountReport::class)->build($this->today, $this->today);

        expect(reportRows($report['voidsByUser']))->toBe([
            ['name' => 'Cajera Ana', 'count' => 1, 'total' => '103.00', 'after_close' => 0],
            ['name' => 'Dueña', 'count' => 1, 'total' => '80.00', 'after_close' => 1],
        ])->and([$report['voids']['count'], $report['voids']['total']->toDecimal(), $report['voids']['after_close']])->toBe([2, '183.00', 1]);

        expect(app(DiscountReport::class)->build($this->today, $this->today, $this->sales->ref->id)['voids']['count'])->toBe(0);
    });

    it('shows the report without inline code', function () {
        $response = $this->actingAs($this->admin)->get(gestion('/admin/reportes/descuentos'))->assertOk()
            ->assertSee('Descuentos por usuario')->assertSee('Cajero Luis')->assertSee('Cumpleaños')
            ->assertSee('Anulaciones')->assertSee('$103.00')->assertDontSee('Amiga');

        expectNoInlineCode($response->getContent());
    });
});

describe('cash sessions (REP-04)', function () {
    beforeEach(function () {
        // Pádel: expected 500 + 280 = 780, counted 770 (−10). Reforma: closed without count.
        app(CloseCashSession::class)->handle($this->sales->pos->staff, $this->sales->padSession, Money::of('770'));
        app(CloseCashSession::class)->handle($this->sales->luis, $this->sales->refSession);
    });

    it('sums shortages, overages, uncounted and adjusted closings', function () {
        $report = app(CashSessionsReport::class);
        $summary = $report->summary($report->query($this->today, $this->today));

        expect([$summary['sessions'], $summary['with_difference'], $summary['uncounted'], $summary['adjusted'], $summary['open']])->toBe([2, 1, 1, 0, 0])
            ->and([$summary['shortage']->toDecimal(), $summary['overage']->toDecimal()])->toBe(['-10.00', '0.00']);
    });

    it('uses the corte in force once adjusted (void after close)', function () {
        app(VoidSale::class)->handle($this->admin, $this->sales->a, 'Cobro doble');

        $report = app(CashSessionsReport::class);
        $summary = $report->summary($report->query($this->today, $this->today));

        // Expected 780 − 80 = 700; counted 770: +70 against the original count.
        expect([$summary['adjusted'], $summary['shortage']->toDecimal(), $summary['overage']->toDecimal()])->toBe([1, '0.00', '70.00'])
            ->and($report->query($this->today, $this->today, null, 'adjusted')->pluck('id')->all())->toBe([$this->sales->padSession->id])
            ->and($report->query($this->today, $this->today, null, 'difference')->pluck('id')->all())->toBe([$this->sales->padSession->id]);

        $this->actingAs($this->admin)->get(gestion('/admin/cajas'))->assertOk()
            ->assertSee('Ajustado')->assertSee('$70.00')->assertSee('Diferencia del cierre original: -$10.00')->assertSee('Sin arqueo');
    });

    it('filters only sessions with a difference', function () {
        $report = app(CashSessionsReport::class);

        expect($report->query($this->today, $this->today, null, 'difference')->pluck('id')->all())->toBe([$this->sales->padSession->id])
            ->and($report->query($this->today, $this->today, null, 'adjusted')->count())->toBe(0)
            ->and($report->query($this->today, $this->today, $this->sales->ref->id)->pluck('id')->all())->toBe([$this->sales->refSession->id]);

        $response = $this->actingAs($this->admin)->get(gestion('/admin/cajas?filter=difference'))->assertOk()
            ->assertSee('Faltantes')->assertSee('-$10.00')->assertDontSee('Reforma</p>', false);
        expectNoInlineCode($response->getContent());

        $this->get(gestion('/admin/cajas?filter=todo'))->assertSessionHasErrors('filter');
    });
});

describe('access', function () {
    it('is admin-only and in Administración mode', function (string $path) {
        $this->actingAs($this->sales->pos->staff)->get(gestion($path))->assertForbidden();

        $this->actingAs($this->admin)->withSession(['active_branch_id' => $this->pad])
            ->get(gestion($path))->assertRedirect(route('gestion.home'));
    })->with(['/admin/reportes', '/admin/reportes/productos', '/admin/reportes/descuentos', '/admin/reportes/exportar?tipo=ventas', '/admin/cajas']);

    it('shows the report index with links that keep the filters', function () {
        $query = 'from='.$this->today->toDateString().'&amp;to='.$this->today->toDateString().'&amp;branch_id='.$this->pad;

        $response = $this->actingAs($this->admin)->get(gestion('/admin/reportes?from='.$this->today->toDateString().'&to='.$this->today->toDateString().'&branch_id='.$this->pad))
            ->assertOk()
            ->assertSee('Productos y toppings')->assertSee('Exportar a CSV')
            ->assertSee(gestion('/admin/reportes/exportar').'?'.$query.'&amp;tipo=ventas', false)
            ->assertSee(gestion('/admin/reportes/productos').'?'.$query, false);
        expectNoInlineCode($response->getContent());

        $this->get(gestion('/'))->assertSee(gestion('/admin/reportes'));
    });
});
