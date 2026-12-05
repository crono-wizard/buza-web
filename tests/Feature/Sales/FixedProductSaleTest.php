<?php

use App\Data\CashReport;
use App\Enums\SaleLineKind;
use App\Events\SaleCompleted;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Size;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Printing\CashReportDocumentBuilder;
use App\Services\Printing\TicketDocumentBuilder;
use App\Services\Sales\PosCatalog;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * P-42 / POS-12: fixed-price products in the POS, mixed with ice creams in
 * one sale; price per branch, availability, ticket and corte.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->brownie = fixedProduct('Brownie', '35.00');
    $this->coffee = fixedProduct('Americano', '30.00', 'Cafetería');
});

function fixedSaleErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('No validation error.');
}

describe('selling a fixed-price product', function () {
    it('stores the line with quantity, category and product_id', function () {
        $sale = sell($this->pos, [fixedSaleLine($this->brownie, 2)]);
        $item = $sale->items()->sole();

        expect($sale->subtotal)->toBe('70.00')->and($sale->total)->toBe('70.00')->and($sale->items_count)->toBe(0)
            ->and($item->kind)->toBe(SaleLineKind::Fixed)
            ->and($item->category_name)->toBe('Panadería')->and($item->category_id)->toBe(productCategory('Panadería')->id)
            ->and($item->product_id)->toBe($this->brownie->id)->and($item->product_name)->toBe('Brownie')
            ->and($item->size_id)->toBeNull()->and($item->topping_mode)->toBeNull()
            ->and([$item->quantity, $item->unit_price, $item->extras_total, $item->subtotal, $item->total])->toBe([2, '35.00', '0.00', '70.00', '70.00']);
    });

    it('marks ice cream lines as Helados', function () {
        $item = sell($this->pos, [posLine($this->pos)])->items()->sole();

        expect($item->kind)->toBe(SaleLineKind::IceCream)->and($item->category_name)->toBe('Helados');
    });

    it('is not sellable without price in the branch', function () {
        $cookie = fixedProduct('Galleta', null);

        expect(fixedSaleErrors(fn () => sell($this->pos, [fixedSaleLine($cookie)])))
            ->toBe(['lines.0.product_id' => ['Galleta no tiene precio en esta sucursal: no se puede vender.']])
            ->and(Sale::acrossBranches()->count())->toBe(0)
            ->and($this->pos->branch->fresh()->last_folio_number)->toBe(0);
    });

    it('charges the override of the branch', function () {
        BranchProductPrice::create(['branch_id' => $this->pos->branch->id, 'product_id' => $this->brownie->id, 'price' => '38.00']);

        expect(sell($this->pos, [fixedSaleLine($this->brownie)])->total)->toBe('38.00');
    });

    it('sells a product without base price where the branch has its own', function () {
        $cookie = fixedProduct('Galleta', null);
        BranchProductPrice::create(['branch_id' => $this->pos->branch->id, 'product_id' => $cookie->id, 'price' => '20.00']);

        expect(sell($this->pos, [fixedSaleLine($cookie, 3)])->total)->toBe('60.00');
    });

    it('is not sellable in a branch where it is not available', function () {
        $other = Branch::factory()->create();
        $this->brownie->forceFill(['all_branches' => false])->save();
        $this->brownie->branches()->attach($other);

        expect(fixedSaleErrors(fn () => sell($this->pos, [fixedSaleLine($this->brownie)])))
            ->toBe(['lines.0.product_id' => ['El producto ya no está disponible en esta sucursal.']]);
    });

    it('is not sellable when inactive or its category is inactive', function () {
        $this->brownie->update(['is_active' => false]);
        productCategory('Cafetería')->update(['is_active' => false]);

        expect(fixedSaleErrors(fn () => sell($this->pos, [fixedSaleLine($this->brownie), fixedSaleLine($this->coffee)])))
            ->toHaveKeys(['lines.0.product_id', 'lines.1.product_id']);
    });

    it('rejects quantities out of 1..99', function (int $quantity) {
        expect(fixedSaleErrors(fn () => sell($this->pos, [fixedSaleLine($this->brownie, $quantity)])))
            ->toBe(['lines.0.quantity' => ['La cantidad debe ser de 1 a 99.']]);
    })->with([0, -1, 100]);

    it('cannot sell an ice cream type as a fixed line, nor a fixed product as an ice cream', function () {
        $iceCreamAsFixed = fixedSaleLine($this->pos->product);
        $fixedAsIceCream = [...posLine($this->pos), 'product_id' => $this->brownie->id];

        expect(array_keys(fixedSaleErrors(fn () => sell($this->pos, [$iceCreamAsFixed, $fixedAsIceCream]))))
            ->toBe(['lines.0.product_id', 'lines.1.product_id']);
    });

    it('does not sell an ice cream size outside its branches', function () {
        $this->pos->size->forceFill(['all_branches' => false])->save();
        $this->pos->size->branches()->attach(Branch::factory()->create());

        expect(fixedSaleErrors(fn () => sell($this->pos, [posLine($this->pos)])))->toHaveKey('lines.0.size_id');
    });
});

describe('mixed sale (ice creams and fixed products)', function () {
    it('prorates the discount over every line', function () {
        // Ice cream sweet 105 + extra Nuez 10 = 115; 2 Brownies 70; 1 Americano 30. Subtotal 215, 10 % = 21.50 → 22,
        // prorated in whole pesos by DiscountCalculator (unchanged): 12 / 7 / 3.
        $pos = $this->pos;
        $sale = sell($pos, [
            posLine($pos, 'sweet', [$pos->sweet], [[$pos->sweet, 'sweet']]),
            fixedSaleLine($this->brownie, 2),
            fixedSaleLine($this->coffee),
        ], 'mixed', ['discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Amiga', 'cash_amount' => '100', 'card_amount' => '93']);

        $items = $sale->items()->orderBy('line_number')->get();
        expect([$sale->subtotal, $sale->discount_total, $sale->total, $sale->items_count])->toBe(['215.00', '22.00', '193.00', 1])
            ->and($items->map(fn (SaleItem $item) => $item->discount_amount)->all())->toBe(['12.00', '7.00', '3.00'])
            ->and($items->sum(fn (SaleItem $item) => (float) $item->discount_amount))->toEqualWithDelta(22.0, 0.001)
            ->and($items->map(fn (SaleItem $item) => $item->total)->all())->toBe(['103.00', '63.00', '27.00'])
            ->and([$sale->cash_amount, $sale->card_amount])->toBe(['100.00', '93.00']);
    });

    it('keeps idempotency and folios', function () {
        Event::fake([SaleCompleted::class]);
        $key = (string) Str::uuid();

        $first = sell($this->pos, [fixedSaleLine($this->brownie), posLine($this->pos)], 'cash', ['key' => $key]);
        $again = sell($this->pos, [fixedSaleLine($this->brownie, 5)], 'cash', ['key' => $key]);
        $next = sell($this->pos, [fixedSaleLine($this->coffee)]);

        expect($again->id)->toBe($first->id)->and($first->folio)->toBe('PAD-000001')->and($next->folio)->toBe('PAD-000002');
        Event::assertDispatchedTimes(SaleCompleted::class, 2);
        Event::assertDispatched(SaleCompleted::class, fn (SaleCompleted $event) => $event->sale->items->pluck('product_id')->contains($this->brownie->id));
    });
});

describe('POS screen and HTTP (POS-12)', function () {
    it('sends one tab per category with the prices of the branch', function () {
        $cookie = fixedProduct('Galleta', null);
        fixedProduct('Rol', '25.00', attributes: ['all_branches' => false]);
        BranchProductPrice::create(['branch_id' => $this->pos->branch->id, 'product_id' => $this->brownie->id, 'price' => '38.00']);

        $data = app(PosCatalog::class)->forBranch($this->pos->branch);
        $tabs = collect($data['tabs']);

        // P-47: the Toppings tab goes right after Helados.
        expect($tabs->pluck('name')->all())->toBe(['Helados', 'Toppings', 'Panadería', 'Cafetería'])
            ->and($tabs[0]['kind'])->toBe('ice_cream')
            ->and($tabs[1]['kind'])->toBe('toppings')
            ->and($tabs[2]['products'])->toBe([
                ['id' => $this->brownie->id, 'name' => 'Brownie', 'price' => '38.00'],
                ['id' => $cookie->id, 'name' => 'Galleta', 'price' => null],
            ])
            ->and(collect($data['products'])->pluck('name')->all())->toBe(['Natural']);
    });

    it('hides inactive categories, categories without products and sizes of other branches', function () {
        productCategory('Cafetería')->update(['is_active' => false]);
        Size::factory()->withPrices()->create(['name' => 'Cono', 'all_branches' => false]);

        $data = app(PosCatalog::class)->forBranch($this->pos->branch);

        expect(collect($data['tabs'])->pluck('name')->all())->toBe(['Helados', 'Toppings', 'Panadería'])
            ->and(collect($data['sizes'])->pluck('name')->all())->toBe(['Grande']);
    });

    it('sells a mixed order through HTTP', function () {
        $this->actingAs($this->pos->staff)->postJson(gestion('/ventas'), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [posLine($this->pos), fixedSaleLine($this->brownie, 2)],
            'discount_type' => 'none',
            'payment_method' => 'cash',
        ])->assertCreated()->assertJsonPath('total', '150.00');

        expect(SaleItem::where('kind', 'fixed')->sole()->quantity)->toBe(2);
    });

    it('validates fixed lines in the request', function () {
        $this->actingAs($this->pos->staff)->postJson(gestion('/ventas'), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [['kind' => 'fixed', 'product_id' => $this->brownie->id, 'quantity' => 'x']],
            'discount_type' => 'none',
            'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
    });

    it('renders the tabs without inline code', function () {
        $response = $this->actingAs($this->pos->staff)->get(gestion('/'))->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('x-on:click="addFixed"', false);

        expectNoInlineCode($response->getContent());
    });
});

describe('ticket and corte', function () {
    it('prints "2 x Brownie" with the line total and the unit price', function () {
        $sale = sell($this->pos, [posLine($this->pos), fixedSaleLine($this->brownie, 2), fixedSaleLine($this->coffee)]);

        $customer = ticketText(app(TicketDocumentBuilder::class)->customer($sale));
        $copy = ticketText(app(TicketDocumentBuilder::class)->cashCopy($sale));

        expect($customer)->toContain('2. 2 x Brownie')->toContain('$70.00')->toContain('$35.00 c/u')
            ->toContain('3. 1 x Americano')->not->toContain('$30.00 c/u')
            ->and($copy)->toContain('2x Brownie')->toContain('1x Americano')->toContain('1x Grande Natural');
    });

    it('breaks the corte down by category and counts Helados apart', function () {
        sell($this->pos, [posLine($this->pos), fixedSaleLine($this->brownie, 2)]);
        sell($this->pos, [fixedSaleLine($this->coffee, 3)]);

        $totals = app(CashSessionSummaryBuilder::class)->build($this->session->fresh());

        expect($totals->count('items_count'))->toBe(1)
            ->and(collect($totals->summary['categories'])->map(fn ($row) => [$row['name'], $row['count'], $row['total']])->all())->toBe([
                ['Cafetería', 3, '90.00'], ['Panadería', 2, '70.00'], ['Helados', 1, '80.00'],
            ])
            ->and(collect($totals->summary['products'])->pluck('name')->all())->toContain('Brownie')
            ->and(collect($totals->summary['sizes'])->pluck('count')->all())->toBe([1])
            ->and(collect($totals->summary['modes'])->pluck('count')->all())->toBe([1]);

        $text = ticketText(app(CashReportDocumentBuilder::class)->build(CashReport::for($this->session->fresh())));
        expect($text)->toContain('Por categoría')->toContain('Panadería x2');
    });

    it('shows fixed lines in the sale detail', function () {
        $sale = sell($this->pos, [fixedSaleLine($this->brownie, 2)]);

        $this->actingAs($this->pos->staff)->get(gestion("/ventas/{$sale->id}"))->assertOk()
            ->assertSee('2 x Brownie')->assertSee('$35.00 c/u');
    });
});
