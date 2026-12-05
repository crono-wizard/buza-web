<?php

use App\Actions\Sales\CompleteSale;
use App\Data\CashReport;
use App\Data\FixedQuote;
use App\Data\PricedLine;
use App\Enums\SaleLineKind;
use App\Enums\ToppingKind;
use App\Models\BranchToppingCategoryPrice;
use App\Models\SaleItem;
use App\Models\SaleItemTopping;
use App\Models\Topping;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Pricing\Money;
use App\Services\Printing\CashReportDocumentBuilder;
use App\Services\Printing\EscPosTicketRenderer;
use App\Services\Printing\HtmlTicketRenderer;
use App\Services\Printing\TicketDocumentBuilder;
use App\Services\Printing\TicketLayout;
use App\Services\Reports\ProductMixReport;
use App\Services\Reports\SalesReport;
use App\Services\Sales\PosCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * P-47: standalone toppings ("2 x Kiwi (extra endulzado)"), sold at the extra
 * price of their category in the branch, alone or mixed with ice creams and
 * fixed-price products; ticket, corte, reports and CSV count them apart.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->kiwi = Topping::factory()->inCategories('sweet', 'healthy')->create(['name' => 'Kiwi']);
    $this->turin = Topping::factory()->inCategories('sweet')->create(['name' => 'Chocolate Turin']);
    $this->brownie = fixedProduct('Brownie', '35.00');
});

/** A POS line of a standalone topping. */
function toppingSaleLine(Topping $topping, string $category, int $quantity = 1): array
{
    return ['kind' => 'topping', 'topping_id' => $topping->id, 'category' => $category, 'quantity' => $quantity, 'note' => null];
}

function toppingSaleErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('No validation error.');
}

/** Rows of a CSV export as arrays (without the BOM). */
function toppingCsv(array $query): array
{
    $body = test()->get(gestion('/admin/reportes/exportar?'.http_build_query($query)))->assertOk()->streamedContent();

    return array_map(str_getcsv(...), array_values(array_filter(explode("\n", substr($body, 3)))));
}

describe('selling standalone toppings', function () {
    it('sells only toppings, with frozen names, the extra price and exactly one standalone child', function () {
        $sale = sell($this->pos, [toppingSaleLine($this->kiwi, 'sweet'), toppingSaleLine($this->turin, 'sweet', 2)]);
        $items = $sale->items()->with('toppings.category')->orderBy('line_number')->get();

        expect([$sale->subtotal, $sale->total, $sale->items_count])->toBe(['30.00', '30.00', 0])
            ->and($items->map(fn (SaleItem $item) => [
                $item->kind, $item->product_id, $item->product_name, $item->category_id, $item->category_name,
                $item->size_id, $item->topping_mode, $item->quantity, $item->unit_price, $item->extras_total, $item->subtotal,
            ])->all())->toBe([
                [SaleLineKind::Topping, null, 'Kiwi', null, 'Toppings sueltos', null, null, 1, '10.00', '0.00', '10.00'],
                [SaleLineKind::Topping, null, 'Chocolate Turin', null, 'Toppings sueltos', null, null, 2, '10.00', '0.00', '20.00'],
            ]);

        foreach ($items as $item) {
            expect($item->toppings)->toHaveCount(1)
                ->and($item->toppings[0]->kind)->toBe(ToppingKind::Standalone)
                ->and($item->toppings[0]->topping_name)->toBe($item->product_name)
                ->and($item->toppings[0]->category->code)->toBe('sweet')
                ->and($item->toppings[0]->unit_price)->toBe('10.00');
        }

        // Renaming the catalog later does not change the sale.
        $this->kiwi->update(['name' => 'Kiwi nuevo']);
        expect($sale->items()->orderBy('line_number')->first()->standaloneLabel())->toBe('Kiwi (extra endulzado)');
    });

    it('charges a topping of both categories in the category it was sold in', function () {
        $sale = sell($this->pos, [toppingSaleLine($this->kiwi, 'sweet'), toppingSaleLine($this->kiwi, 'healthy')]);

        expect($sale->items()->orderBy('line_number')->get()->map(fn (SaleItem $item) => [$item->standaloneLabel(), $item->unit_price])->all())
            ->toBe([['Kiwi (extra endulzado)', '10.00'], ['Kiwi (extra sanísimo)', '15.00']]);
    });

    it('uses the extra price of the branch', function () {
        BranchToppingCategoryPrice::create(['branch_id' => $this->pos->branch->id, 'topping_category_id' => $this->pos->categories['sweet']->id, 'extra_price' => '12.50']);

        expect(sell($this->pos, [toppingSaleLine($this->turin, 'sweet', 2)])->total)->toBe('25.00');
    });

    it('does not sell a topping standalone where its extra price is $0', function () {
        BranchToppingCategoryPrice::create(['branch_id' => $this->pos->branch->id, 'topping_category_id' => $this->pos->categories['healthy']->id, 'extra_price' => '0.00']);

        expect(toppingSaleErrors(fn () => sell($this->pos, [toppingSaleLine($this->kiwi, 'sweet'), toppingSaleLine($this->kiwi, 'healthy')])))
            ->toBe(['lines.1.category' => ['Sanísimos no tiene precio de extra en esta sucursal: Kiwi no se vende suelto.']]);

        // Inside an ice cream, a $0 extra is still charged at $0 (unchanged).
        expect(sell($this->pos, [posLine($this->pos, 'healthy', [], [[$this->pos->healthy, 'healthy']])])->total)->toBe('115.00');
    });

    it('rejects an inactive topping, a topping of another category, an unknown category and quantities out of 1..99', function (Closure $line, string $field) {
        expect(toppingSaleErrors(fn () => sell($this->pos, [$line()])))->toHaveKey("lines.0.{$field}");
    })->with([
        'inactive topping' => [fn () => toppingSaleLine(Topping::factory()->inactive()->inCategories('sweet')->create(), 'sweet'), 'topping_id'],
        'topping of another category' => [fn () => toppingSaleLine(test()->turin, 'healthy'), 'topping_id'],
        'unknown category' => [fn () => toppingSaleLine(test()->kiwi, 'salty'), 'category'],
        'quantity 0' => [fn () => toppingSaleLine(test()->kiwi, 'sweet', 0), 'quantity'],
        'quantity 100' => [fn () => toppingSaleLine(test()->kiwi, 'sweet', 100), 'quantity'],
    ]);

    it('mixes toppings with an ice cream and a fixed product, prorating the discount', function () {
        // Ice cream none 80; 2 Brownies 70; 2 x Kiwi endulzado 20; 1 x Kiwi sanísimo 15. Subtotal 185, 10 % = 18.50 → 19.
        $pos = $this->pos;
        $sale = sell($pos, [posLine($pos), fixedSaleLine($this->brownie, 2), toppingSaleLine($this->kiwi, 'sweet', 2), toppingSaleLine($this->kiwi, 'healthy')],
            'cash', ['discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Amiga']);
        $items = $sale->items()->orderBy('line_number')->get();

        expect([$sale->subtotal, $sale->discount_total, $sale->total, $sale->items_count])->toBe(['185.00', '19.00', '166.00', 1])
            ->and($items->sum(fn (SaleItem $item) => (float) $item->discount_amount))->toEqualWithDelta(19.0, 0.001)
            ->and($items->every(fn (SaleItem $item) => Money::of($item->total)->equals(Money::of($item->subtotal)->minus(Money::of($item->discount_amount)))))->toBeTrue()
            ->and($items->pluck('kind')->all())->toBe([SaleLineKind::IceCream, SaleLineKind::Fixed, SaleLineKind::Topping, SaleLineKind::Topping]);
    });

    it('sells toppings through HTTP and validates the line', function () {
        $this->actingAs($this->pos->staff)->postJson(gestion('/ventas'), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [toppingSaleLine($this->kiwi, 'healthy', 2), fixedSaleLine($this->brownie)],
            'discount_type' => 'none',
            'payment_method' => 'cash',
        ])->assertCreated()->assertJsonPath('total', '65.00');

        $this->actingAs($this->pos->staff)->postJson(gestion('/ventas'), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [['kind' => 'topping', 'category' => 'sweet', 'quantity' => 1]],
            'discount_type' => 'none',
            'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('lines.0.topping_id');
    });

    it('never stores a topping line without its one standalone child, nor a standalone child elsewhere', function () {
        $guard = new ReflectionMethod(CompleteSale::class, 'ensureOneStandalone');
        $action = app(CompleteSale::class);
        $orphan = new PricedLine(null, null, null, new FixedQuote(Money::of('10'), 1, SaleLineKind::Topping), [], [], null);
        $standalone = ['kind' => ToppingKind::Standalone->value];

        expect(fn () => $guard->invoke($action, $orphan, []))->toThrow(LogicException::class)
            ->and(fn () => $guard->invoke($action, $orphan, [$standalone, $standalone]))->toThrow(LogicException::class)
            ->and(fn () => $guard->invoke($action, new PricedLine($this->brownie, $this->brownie->category, null, new FixedQuote(Money::of('35'), 1), [], [], null), [$standalone]))
            ->toThrow(LogicException::class);

        // Every topping line of a real sale has exactly one standalone child; no other line has one.
        sell($this->pos, [posLine($this->pos, 'sweet', [$this->pos->sweet], [[$this->pos->sweet, 'sweet']]), toppingSaleLine($this->kiwi, 'sweet', 3)]);
        expect(SaleItem::where('kind', 'topping')->withCount(['toppings as standalone_count' => fn ($q) => $q->where('kind', 'standalone')])->pluck('standalone_count')->all())->toBe([1])
            ->and(SaleItemTopping::where('kind', 'standalone')->whereHas('item', fn ($q) => $q->where('kind', '<>', 'topping'))->exists())->toBeFalse();
    });
});

describe('POS catalog', function () {
    it('adds the Toppings tab after Helados with the price, label and whether each category sells standalone', function () {
        BranchToppingCategoryPrice::create(['branch_id' => $this->pos->branch->id, 'topping_category_id' => $this->pos->categories['healthy']->id, 'extra_price' => '0.00']);

        $data = app(PosCatalog::class)->forBranch($this->pos->branch);

        expect(collect($data['tabs'])->pluck('kind')->all())->toBe(['ice_cream', 'toppings', 'fixed'])
            ->and(collect($data['categories'])->map(fn ($c) => [$c['code'], $c['extraPrice'], $c['standalone'], $c['extraLabel']])->all())->toBe([
                ['sweet', '10.00', true, 'extra endulzado'],
                ['healthy', '0.00', false, 'extra sanísimo'],
            ]);
    });

    it('hides the Toppings tab when no category has an extra price above $0', function () {
        foreach ($this->pos->categories as $category) {
            BranchToppingCategoryPrice::create(['branch_id' => $this->pos->branch->id, 'topping_category_id' => $category->id, 'extra_price' => '0.00']);
        }

        expect(collect(app(PosCatalog::class)->forBranch($this->pos->branch)['tabs'])->pluck('kind')->all())->toBe(['ice_cream', 'fixed']);
    });

    it('renders the Toppings tab without inline code', function () {
        $response = $this->actingAs($this->pos->staff)->get(gestion('/'))->assertOk()
            ->assertSee('x-on:click="addStandalone"', false)->assertSee('x-text="standaloneHeader"', false);

        expectNoInlineCode($response->getContent());
    });
});

describe('ticket, copy and corte', function () {
    it('prints "2 x Kiwi (extra endulzado)" with the amount and the unit price', function () {
        $sale = sell($this->pos, [posLine($this->pos), toppingSaleLine($this->kiwi, 'sweet', 2), toppingSaleLine($this->turin, 'sweet')]);

        $customer = ticketText(app(TicketDocumentBuilder::class)->customer($sale));
        // 32 columns: long lines wrap, so compare with the line breaks as spaces.
        $copy = preg_replace('/\s+/', ' ', ticketText(app(TicketDocumentBuilder::class)->cashCopy($sale)));

        expect($customer)->toContain('2. 2 x Kiwi (extra endulzado)')->toContain('$20.00')->toContain('$10.00 c/u')
            ->toContain('3. 1 x Chocolate Turin (extra')
            ->and($copy)->toContain('2x Kiwi (extra endulzado)')->toContain('1x Chocolate Turin (extra endulzado)')->toContain('1x Grande Natural')
            ->not->toContain('Toppings: ');
    });

    it('wraps a long topping name on 58 mm without cutting the amount, in ESC/POS and HTML', function () {
        $long = Topping::factory()->inCategories('sweet')->create(['name' => 'Cereal de arroz inflado con chocolate']);
        $sale = sell($this->pos, [toppingSaleLine($long, 'sweet', 2)]);
        $document = app(TicketDocumentBuilder::class)->customer($sale);

        // ESC/POS: 32 columns, words kept, the amount whole at the end of the last line of the label.
        $lines = array_column(app(TicketLayout::class)->lines($document), 'text');
        $start = collect($lines)->search(fn (string $line) => str_starts_with($line, '1. 2 x Cereal'));
        $row = array_slice($lines, $start, 3);

        expect($document->columns())->toBe(32)
            ->and(collect($lines)->every(fn (string $line) => mb_strlen($line) <= 32))->toBeTrue()
            ->and(preg_replace('/\s+/', ' ', implode(' ', $row)))->toContain('1. 2 x Cereal de arroz inflado con chocolate (extra endulzado) $20.00')
            ->and(collect($row)->filter(fn (string $line) => str_ends_with($line, '$20.00'))->count())->toBe(1)
            ->and(app(EscPosTicketRenderer::class)->render($document))->toContain('$20.00');

        // HTML: the whole label in the left span (it wraps), the amount alone in the right one, at 48 mm.
        $html = app(HtmlTicketRenderer::class)->render([$document])->getContent();
        expect($html)->toContain('<span>1. 2 x Cereal de arroz inflado con chocolate (extra endulzado)</span><span>$20.00</span>')
            ->not->toContain('ticket--80');

        $css = file_get_contents(resource_path('css/ticket.css'));
        expect($css)->toMatch('/\.ticket__row > span:first-child \{[^}]*min-width: 0;/')
            ->toMatch('/\.ticket__row > span:last-child \{[^}]*flex-shrink: 0;/')
            ->toMatch('/\.ticket__line \{[^}]*overflow-wrap: anywhere;/');
    });

    it('counts standalone toppings apart in the corte, not as ice creams nor products', function () {
        sell($this->pos, [posLine($this->pos), fixedSaleLine($this->brownie), toppingSaleLine($this->kiwi, 'sweet', 2)]);
        sell($this->pos, [toppingSaleLine($this->kiwi, 'healthy')]);

        $totals = app(CashSessionSummaryBuilder::class)->build($this->session->fresh());

        expect($totals->count('items_count'))->toBe(1)
            ->and($totals->summary['standalone'])->toBe(['count' => 3, 'total' => '35.00'])
            ->and(collect($totals->summary['products'])->pluck('name')->sort()->values()->all())->toBe(['Brownie', 'Natural'])
            ->and(collect($totals->summary['categories'])->firstWhere('name', 'Toppings sueltos'))->toBe(['name' => 'Toppings sueltos', 'count' => 3, 'total' => '35.00'])
            ->and(collect($totals->summary['toppings'])->firstWhere('name', 'Kiwi'))->toBe([
                'name' => 'Kiwi', 'included' => 0, 'extra' => 0, 'standalone' => 3, 'extras_total' => '0.00', 'standalone_total' => '35.00',
            ]);

        $text = ticketText(app(CashReportDocumentBuilder::class)->build(CashReport::for($this->session->fresh())));
        expect($text)->toContain('Toppings sueltos x3')->toContain('3 suelto');

        $this->actingAs($this->pos->staff)->get(gestion('/caja'))->assertOk()->assertSee('Toppings sueltos')->assertSee('3 sueltos');
    });

    it('shows the topping line in the sale detail', function () {
        $sale = sell($this->pos, [toppingSaleLine($this->kiwi, 'sweet', 2)]);

        $this->actingAs($this->pos->staff)->get(gestion("/ventas/{$sale->id}"))->assertOk()
            ->assertSee('2 x Kiwi (extra endulzado)')->assertSee('$10.00 c/u');
    });
});

describe('reports and CSV', function () {
    beforeEach(function () {
        sell($this->pos, [posLine($this->pos, 'sweet', [$this->kiwi], [[$this->kiwi, 'sweet']]), fixedSaleLine($this->brownie), toppingSaleLine($this->kiwi, 'sweet', 2)]);
        sell($this->pos, [toppingSaleLine($this->kiwi, 'healthy')]);
        $this->today = now()->toImmutable()->startOfDay();
        $this->actingAs(adminUser());
    });

    it('counts standalone toppings on the panel without changing the average per ice cream', function () {
        $metrics = app(SalesReport::class)->build($this->today, $this->today)['metrics'];

        // Ice cream sweet 105 + extra 10 = 115 (the only ice cream line).
        expect([$metrics['items'], $metrics['other_items'], $metrics['topping_items']])->toBe([1, 1, 3])
            ->and($metrics['average_item']->toDecimal())->toBe('115.00')
            ->and($metrics['net']->toDecimal())->toBe('185.00');

        $this->get(gestion('/'))->assertSee('Toppings sueltos');
    });

    it('adds "sueltos" to the top of toppings and per category, and keeps them out of the products', function () {
        $report = app(ProductMixReport::class)->build($this->today, $this->today);
        $kiwi = collect($report['toppings'])->firstWhere('name', 'Kiwi');

        expect([$kiwi['included'], $kiwi['extra'], $kiwi['standalone'], $kiwi['total']])->toBe([1, 1, 3, 5])
            ->and([$kiwi['extras_total']->toDecimal(), $kiwi['standalone_total']->toDecimal()])->toBe(['10.00', '35.00'])
            ->and(collect($report['categories'])->map(fn ($row) => [$row['name'], $row['standalone'], $row['standalone_total']->toDecimal()])->all())
            ->toBe([['Endulzados', 2, '20.00'], ['Sanísimos', 1, '15.00']])
            ->and(collect($report['products'])->pluck('name')->sort()->values()->all())->toBe(['Brownie', 'Natural'])
            ->and(collect($report['products'])->sum('percent'))->toBe(100)
            ->and(collect($report['product_categories'])->firstWhere('name', 'Toppings sueltos')['count'])->toBe(3);

        $this->get(gestion('/admin/reportes/productos'))->assertOk()->assertSee('Sueltos')->assertSee('Importe sueltos');
    });

    it('exports "2 x Kiwi (extra endulzado)" and a "Toppings sueltos" column per sale and per day', function () {
        $date = $this->today->toDateString();
        $sales = toppingCsv(['tipo' => 'ventas', 'from' => $date, 'to' => $date]);
        $days = toppingCsv(['tipo' => 'dias', 'from' => $date, 'to' => $date]);

        expect(array_slice($sales[0], 5, 4))->toBe(['Helados', 'Otras piezas', 'Toppings sueltos', 'Detalle'])
            ->and(array_map(fn (array $row) => array_slice($row, 5, 4), array_slice($sales, 1)))->toBe([
                ['1', '1', '2', 'Natural Grande Endulzados: Kiwi; extra: Kiwi | 1 x Brownie | 2 x Kiwi (extra endulzado)'],
                ['0', '0', '1', '1 x Kiwi (extra sanísimo)'],
            ])
            ->and(array_slice($days[0], 3, 3))->toBe(['Helados', 'Otras piezas', 'Toppings sueltos'])
            ->and(array_slice($days[1], 2, 4))->toBe(['2', '1', '1', '3']);
    });
});

describe('existing sales', function () {
    it('reads ice cream and fixed lines as before', function () {
        $sale = sell($this->pos, [posLine($this->pos, 'mixed', [$this->pos->sweet]), fixedSaleLine($this->brownie, 2)]);
        $items = $sale->items()->orderBy('line_number')->get();

        expect($items->map(fn (SaleItem $item) => [$item->isIceCream(), $item->isFixed(), $item->isTopping(), $item->standaloneTopping()])->all())
            ->toBe([[true, false, false, null], [false, true, false, null]])
            ->and(DB::table('sale_item_toppings')->where('kind', 'standalone')->count())->toBe(0);
    });
});
