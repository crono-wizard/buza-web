<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\ToppingMode;
use App\Events\SaleCompleted;
use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\BranchToppingCategoryPrice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItemTopping;
use App\Models\Setting;
use App\Models\Size;
use App\Models\Topping;
use App\Models\User;
use App\Services\Sales\FolioGenerator;
use App\Services\Settings\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * POS-02, POS-05..09 / HU-05..HU-08: the server prices, folios and stores the sale.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
});

function validationErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('No validation error.');
}

describe('pricing (POS-03, POS-07)', function () {
    it('stores a sale with frozen names and prices', function () {
        $pos = $this->pos;
        $sale = sell($pos, [posLine($pos, 'sweet', [$pos->sweet, $pos->both], [[$pos->sweet, 'sweet']], 'Sin hielo')]);

        expect($sale->folio)->toBe('PAD-000001')
            ->and($sale->folio_number)->toBe(1)
            ->and($sale->subtotal)->toBe('115.00')
            ->and($sale->total)->toBe('115.00')
            ->and($sale->payment_method)->toBe(PaymentMethod::Cash)
            ->and($sale->cash_amount)->toBe('115.00')
            ->and($sale->card_amount)->toBe('0.00')
            ->and($sale->status)->toBe(SaleStatus::Completed)
            ->and($sale->cash_session_id)->toBe($this->session->id)
            ->and($sale->business_date->isToday())->toBeTrue();

        $item = $sale->items()->sole();
        expect($item->only(['line_number', 'product_name', 'size_name', 'included_toppings', 'unit_price', 'extras_total', 'subtotal', 'discount_amount', 'total', 'note']))
            ->toBe(['line_number' => 1, 'product_name' => 'Natural', 'size_name' => 'Grande', 'included_toppings' => 3,
                'unit_price' => '105.00', 'extras_total' => '10.00', 'subtotal' => '115.00', 'discount_amount' => '0.00', 'total' => '115.00', 'note' => 'Sin hielo']);

        expect($item->toppings->map(fn ($t) => [$t->topping_name, $t->kind->value, $t->unit_price])->all())
            ->toBe([['Nuez', 'included', '0.00'], ['Fresa', 'included', '0.00'], ['Nuez', 'extra', '10.00']]);

        // Renaming the catalog later does not change the sale.
        $pos->product->update(['name' => 'Natural nuevo']);
        expect($sale->items()->sole()->product_name)->toBe('Natural');
    });

    it('uses the prices of the branch (HU-05 CA1)', function () {
        $pos = $this->pos;
        BranchSizePrice::create(['branch_id' => $pos->branch->id, 'size_price_id' => $pos->size->priceFor(ToppingMode::Mixed)->id, 'price' => '120.00']);
        BranchToppingCategoryPrice::create(['branch_id' => $pos->branch->id, 'topping_category_id' => $pos->categories['healthy']->id, 'extra_price' => '18.00']);

        $sale = sell($pos, [posLine($pos, 'mixed', [$pos->both], [[$pos->healthy, 'healthy'], [$pos->both, 'healthy']])]);

        expect($sale->total)->toBe('156.00');
    });

    it('adds several lines', function () {
        $pos = $this->pos;
        $sale = sell($pos, [posLine($pos), posLine($pos, 'healthy', [$pos->healthy]), posLine($pos, 'mixed', [], [[$pos->both, 'sweet']])]);

        expect($sale->subtotal)->toBe('320.00')
            ->and($sale->items_count)->toBe(3)
            ->and($sale->items->pluck('line_number')->all())->toBe([1, 2, 3]);
    });

    it('records the first category of the mode for an included topping in both', function () {
        $pos = $this->pos;
        sell($pos, [posLine($pos, 'mixed', [$pos->both]), posLine($pos, 'healthy', [$pos->both])]);

        expect(SaleItemTopping::orderBy('id')->get()->map(fn ($t) => $t->category->code)->all())->toBe(['sweet', 'healthy']);
    });

    it('rejects invalid lines', function (Closure $line, string $field, string $message) {
        $errors = validationErrors(fn () => sell($this->pos, [posLine($this->pos), $line($this->pos)]));

        expect($errors)->toHaveKey("lines.1.{$field}")
            ->and($errors["lines.1.{$field}"][0])->toContain($message);
    })->with([
        'too many included (HU-05 CA2)' => [fn ($pos) => posLine($pos, 'healthy', [$pos->healthy, $pos->both, Topping::factory()->inCategories('healthy')->create()]), 'included', 'hasta 2'],
        'topping of another category' => [fn ($pos) => posLine($pos, 'sweet', [$pos->healthy]), 'included', 'no está disponible'],
        'repeated included' => [fn ($pos) => posLine($pos, 'sweet', [$pos->sweet, $pos->sweet]), 'included', 'repetido'],
        'extra in none (P-46)' => [fn ($pos) => posLine($pos, 'none', [], [[$pos->sweet, 'sweet']]), 'topping_mode', 'Sin toppings'],
        'extra of an unknown category' => [fn ($pos) => posLine($pos, 'mixed', [], [[$pos->sweet, 'salty']]), 'extras', 'no admite'],
        'extra topping not in its category (HU-05 CA4)' => [fn ($pos) => posLine($pos, 'mixed', [], [[$pos->healthy, 'sweet']]), 'extras', 'necesita un topping'],
        'toppings in none' => [fn ($pos) => posLine($pos, 'none', [$pos->sweet]), 'topping_mode', 'Sin toppings'],
        'inactive topping' => [fn ($pos) => posLine($pos, 'sweet', [Topping::factory()->inactive()->inCategories('sweet')->create()]), 'included', 'no está disponible'],
        'inactive product' => [fn ($pos) => [...posLine($pos), 'product_id' => Product::factory()->inactive()->create()->id], 'product_id', 'ya no está disponible'],
        'inactive size' => [fn ($pos) => [...posLine($pos), 'size_id' => Size::factory()->inactive()->create()->id], 'size_id', 'ya no está disponible'],
        'unknown mode' => [fn ($pos) => [...posLine($pos), 'topping_mode' => 'triple'], 'topping_mode', 'no es válida'],
    ]);

    it('charges extras of the other category in Endulzados and Sanísimos (P-46)', function () {
        $pos = $this->pos;
        $sale = sell($pos, [posLine($pos, 'sweet', [$pos->sweet], [[$pos->healthy, 'healthy']]), posLine($pos, 'healthy', [], [[$pos->sweet, 'sweet']])]);

        expect($sale->items->map->only(['unit_price', 'extras_total', 'subtotal'])->all())->toBe([
            ['unit_price' => '105.00', 'extras_total' => '15.00', 'subtotal' => '120.00'],
            ['unit_price' => '115.00', 'extras_total' => '10.00', 'subtotal' => '125.00'],
        ])
            ->and(SaleItemTopping::where('kind', 'extra')->orderBy('id')->get()->map(fn ($t) => [$t->topping_name, $t->category->code, $t->unit_price])->all())
            ->toBe([['Granola', 'healthy', '15.00'], [$pos->sweet->name, 'sweet', '10.00']]);
    });

    it('allows at most 10 extras per category', function () {
        $pos = $this->pos;
        $ten = array_fill(0, 10, [$pos->sweet, 'sweet']);

        expect(sell($pos, [posLine($pos, 'sweet', [], $ten)])->total)->toBe('205.00');
        expect(validationErrors(fn () => sell($pos, [posLine($pos, 'sweet', [], [...$ten, [$pos->both, 'sweet']])])))->toHaveKey('lines.0.extras');
    });

    it('needs at least one line', function () {
        expect(validationErrors(fn () => sell($this->pos, [])))->toHaveKey('lines');
    });
});

describe('discounts (POS-05, HU-06)', function () {
    it('prorates 10 % of $185 = $19 with the remainder on the last line', function () {
        $pos = $this->pos;
        // 80 (none) + 105 (sweet) = 185.
        $sale = sell($pos, [posLine($pos), posLine($pos, 'sweet')], 'cash', ['discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Cumpleaños']);

        expect($sale->discount_total)->toBe('19.00')
            ->and($sale->discount_value)->toBe('10.00')
            ->and($sale->total)->toBe('166.00')
            ->and($sale->discount_reason)->toBe('Cumpleaños')
            ->and($sale->items->pluck('discount_amount')->all())->toBe(['8.00', '11.00'])
            ->and($sale->items->pluck('total')->all())->toBe(['72.00', '94.00']);
    });

    it('rounds amount discounts to whole pesos', function () {
        $pos = $this->pos;

        expect(sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'amount', 'discount_value' => '20.50', 'discount_reason' => 'Promo'])->total)->toBe('59.00');
    });

    it('requires a reason and an amount not above the subtotal (HU-06 CA3)', function () {
        $pos = $this->pos;

        expect(validationErrors(fn () => sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'amount', 'discount_value' => '10', 'discount_reason' => '  '])))->toHaveKey('discount_reason')
            ->and(validationErrors(fn () => sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'amount', 'discount_value' => '80.01', 'discount_reason' => 'X'])))->toHaveKey('discount_value')
            ->and(validationErrors(fn () => sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'percent', 'discount_value' => '101', 'discount_reason' => 'X'])))->toHaveKey('discount_value');
    });

    it('allows a full discount paid with $0', function () {
        $pos = $this->pos;
        $sale = sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'percent', 'discount_value' => '100', 'discount_reason' => 'Cortesía']);

        expect($sale->total)->toBe('0.00')->and($sale->cash_amount)->toBe('0.00');
    });

    it('caps the staff discount when the admin set a cap (HU-06 CA4)', function () {
        $pos = $this->pos;
        app(Settings::class)->put(Settings::POS_DISCOUNT_MAX_PERCENT, 10);
        $options = fn (string $value) => ['discount_type' => 'amount', 'discount_value' => $value, 'discount_reason' => 'Promo'];

        // 10 % of 185 = 18.50 → cap $18.
        expect(sell($pos, [posLine($pos), posLine($pos, 'sweet')], 'cash', $options('18'))->discount_total)->toBe('18.00');

        $errors = validationErrors(fn () => sell($pos, [posLine($pos), posLine($pos, 'sweet')], 'cash', $options('19')));
        expect($errors['discount_value'][0])->toBe('El descuento máximo permitido es 10 % del subtotal ($18.00).');
    });

    it('does not cap the admin', function () {
        $pos = $this->pos;
        app(Settings::class)->put(Settings::POS_DISCOUNT_MAX_PERCENT, 10);

        expect(sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'percent', 'discount_value' => '50', 'discount_reason' => 'Dueña'], adminUser())->total)->toBe('40.00');
    });

    it('has no cap by default', function () {
        $pos = $this->pos;

        expect(Setting::count())->toBe(0)
            ->and(sell($pos, [posLine($pos)], 'cash', ['discount_type' => 'percent', 'discount_value' => '90', 'discount_reason' => 'X'])->total)->toBe('8.00');
    });
});

describe('payment (POS-06, HU-07)', function () {
    it('pays by card', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'card');

        expect([$sale->cash_amount, $sale->card_amount, $sale->cash_received])->toBe(['0.00', '80.00', null]);
    });

    it('keeps the cash received and gives the change', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'cash', ['cash_received' => '100']);

        expect($sale->cash_received)->toBe('100.00')->and($sale->change()->toDecimal())->toBe('20.00');
        expect(validationErrors(fn () => sell($this->pos, [posLine($this->pos)], 'cash', ['cash_received' => '79.99'])))->toHaveKey('cash_received');
    });

    it('splits a pago mixto that adds up exactly', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'mixed', ['cash_amount' => '30', 'card_amount' => '50', 'cash_received' => '50']);

        expect([$sale->payment_method, $sale->cash_amount, $sale->card_amount])->toBe([PaymentMethod::Mixed, '30.00', '50.00'])
            ->and($sale->change()->toDecimal())->toBe('20.00');
    });

    it('rejects a pago mixto that does not add up (HU-07 CA1)', function (?string $cash, ?string $card) {
        expect(validationErrors(fn () => sell($this->pos, [posLine($this->pos)], 'mixed', ['cash_amount' => $cash, 'card_amount' => $card])))->toHaveKey('cash_amount');
    })->with([['30', '49.99'], ['30', '50.01'], ['0', '80'], ['80', '0'], [null, '80'], ['30', null]]);

    it('uses the server total, not the client one', function () {
        // The discount changes the total: the mixed parts must match the server total.
        expect(validationErrors(fn () => sell($this->pos, [posLine($this->pos)], 'mixed', ['cash_amount' => '40', 'card_amount' => '40', 'discount_type' => 'amount', 'discount_value' => '10', 'discount_reason' => 'X'])))
            ->toHaveKey('cash_amount');
    });
});

describe('folios (POS-07, HU-08 CA1, CA4)', function () {
    it('numbers consecutively per branch', function () {
        $pos = $this->pos;
        $other = posSetupBranch('REF');

        $first = sell($pos, [posLine($pos)]);
        $second = sell($pos, [posLine($pos)]);
        $elsewhere = sell($other, [posLine($pos)]);
        $third = sell($pos, [posLine($pos)]);

        expect([$first->folio, $second->folio, $third->folio, $elsewhere->folio])->toBe(['PAD-000001', 'PAD-000002', 'PAD-000003', 'REF-000001'])
            ->and($pos->branch->fresh()->last_folio_number)->toBe(3);
    });

    it('continues after the issued folios of the branch', function () {
        $this->pos->branch->forceFill(['last_folio_number' => 41])->save();

        expect(sell($this->pos, [posLine($this->pos)])->folio)->toBe('PAD-000042');
    });

    it('locks the branch row to take the folio', function () {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        sell($this->pos, [posLine($this->pos)]);

        expect(collect($queries)->contains(fn (string $sql) => str_contains($sql, 'from `branches`') && str_contains($sql, 'for update')))->toBeTrue()
            ->and(collect($queries)->contains(fn (string $sql) => str_contains($sql, 'from `cash_sessions`') && str_contains($sql, 'for update')))->toBeTrue();
    });

    it('does not use a folio when the sale fails', function () {
        Event::listen(SaleCompleted::class, fn () => null);
        $pos = $this->pos;

        try {
            DB::transaction(function () use ($pos) {
                sell($pos, [posLine($pos)]);

                throw new RuntimeException('falla después de guardar');
            });
        } catch (RuntimeException) {
        }

        expect(Sale::acrossBranches()->count())->toBe(0)
            ->and($pos->branch->fresh()->last_folio_number)->toBe(0)
            ->and(sell($pos, [posLine($pos)])->folio)->toBe('PAD-000001');
    });

    it('cannot store the same folio twice (UNIQUE)', function () {
        $sale = sell($this->pos, [posLine($this->pos)]);
        $copy = collect($sale->getAttributes())->except(['id', 'idempotency_key'])->all();

        expect(fn () => DB::table('sales')->insert($copy))->toThrow(UniqueConstraintViolationException::class);
        expect(fn () => DB::table('sales')->insert([...$copy, 'folio' => 'PAD-999999']))->toThrow(UniqueConstraintViolationException::class);
    });

    it('cannot take a folio outside a transaction', function () {
        // The tests always run inside the RefreshDatabase transaction: simulate level 0.
        DB::partialMock()->shouldReceive('transactionLevel')->andReturn(0);

        expect(fn () => app(FolioGenerator::class)->nextRegular($this->pos->branch))->toThrow(LogicException::class);
    });
});

describe('idempotency (POS-09)', function () {
    it('returns the same sale for the same key', function () {
        Event::fake([SaleCompleted::class]);
        $pos = $this->pos;
        $key = (string) Str::uuid();

        $first = sell($pos, [posLine($pos)], 'cash', ['key' => $key]);
        $second = sell($pos, [posLine($pos, 'sweet')], 'card', ['key' => $key]);

        expect($second->id)->toBe($first->id)
            ->and(Sale::acrossBranches()->count())->toBe(1)
            ->and($pos->branch->fresh()->last_folio_number)->toBe(1);
        Event::assertDispatchedTimes(SaleCompleted::class, 1);
    });

    it('does not let another user reuse a key', function () {
        $pos = $this->pos;
        $key = (string) Str::uuid();
        sell($pos, [posLine($pos)], 'cash', ['key' => $key]);

        expect(validationErrors(fn () => sell($pos, [posLine($pos)], 'cash', ['key' => $key], User::factory()->forBranches($pos->branch)->create())))
            ->toHaveKey('idempotency_key');
    });

    it('enforces the key in the database', function () {
        $sale = sell($this->pos, [posLine($this->pos)]);

        expect(fn () => DB::table('sales')->insert([...collect($sale->getAttributes())->except(['id'])->all(), 'folio' => 'PAD-999999', 'folio_number' => 999999]))
            ->toThrow(UniqueConstraintViolationException::class);
    });
});

describe('cash session (POS-01, CAJ-09)', function () {
    it('needs an open session', function () {
        app(CloseCashSession::class)->handle($this->pos->staff, $this->session);

        expect(validationErrors(fn () => sell($this->pos, [posLine($this->pos)])))->toHaveKey('session');
    });

    it('is blocked by a session of a previous day', function () {
        $this->session->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        expect(validationErrors(fn () => sell($this->pos, [posLine($this->pos)]))['session'][0])->toContain('día anterior');
    });

    it('uses the open session of the branch for an admin in Venta (POS-11)', function () {
        $sale = sell($this->pos, [posLine($this->pos)], 'cash', [], adminUser());

        expect($sale->cash_session_id)->toBe($this->session->id);
    });

    it('fires SaleCompleted after commit', function () {
        Event::fake([SaleCompleted::class]);

        $sale = sell($this->pos, [posLine($this->pos)]);

        Event::assertDispatched(SaleCompleted::class, fn ($event) => $event->sale->is($sale));
    });
});

/** Another branch with its own open session, sharing the catalog of $this->pos. */
function posSetupBranch(string $code): object
{
    $branch = Branch::factory()->create(['code' => $code]);
    $staff = User::factory()->forBranches($branch)->create();
    openCash($staff, $branch);

    return (object) [...(array) test()->pos, 'branch' => $branch, 'staff' => $staff];
}
