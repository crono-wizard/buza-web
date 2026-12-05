<?php

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Enums\ToppingMode;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Size;
use App\Models\SizePrice;
use App\Models\Topping;
use App\Models\User;
use App\Services\Reports\ProductMixReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * MIG-01..09, REP-06 (P-02, P-45): buza:import-legacy-sales brings the legacy
 * sales history into PAD as read-only is_legacy sales, with no cash session.
 */

beforeEach(function () {
    $this->pad = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
    $this->ref = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
    importCatalog(salesDb())->assertSuccessful();
});

afterEach(function () {
    File::delete(File::glob(storage_path('framework/testing/legacy-*.db')));
});

/**
 * A legacy copy with these sale lines and the catalog of the legacy tables:
 * Chico, Grande and Cono; toppings Mazapan (endulzados), Sal (sanísimos), Kiwi
 * (both), Arandano, Arandanos and Uva; extras 10 / 15.
 *
 * @param  list<array<string, mixed>>  $lines  legacyLine() rows
 */
function salesDb(array $lines = []): string
{
    return legacyDb([
        'tamanos' => [[1, 'Chico', 75, 1, 1], [2, 'Grande', 80, 2, 1], [3, 'Cono', 50, 3, 0]],
        'precios_tam' => [
            [1, 'endulzados', 85, 2], [1, 'sanisimos', 95, 2], [1, 'combinados', 95, 2],
            [2, 'endulzados', 105, 3], [2, 'sanisimos', 115, 2], [2, 'combinados', 115, 2],
            [3, 'endulzados', 55, 1], [3, 'sanisimos', 70, 1], [3, 'combinados', 85, 2],
        ],
        'toppings' => [
            ['Mazapan', 'endulzados', 1], ['Sal', 'sanisimos', 1], ['Kiwi', 'sanisimos', 1], ['Kiwi', 'endulzados', 1],
            ['Arandano', 'sanisimos', 1], ['Arandanos', 'endulzados', 1], ['Uva', 'sanisimos', 0],
        ],
        'ventas' => [],
        'lines' => $lines,
    ]);
}

function importSales(string $path, array $options = [])
{
    return test()->artisan('buza:import-legacy-sales', ['path' => $path, '--force' => true, ...$options]);
}

function legacySale(string $folio): Sale
{
    return Sale::acrossBranches()->where('folio', $folio)->sole();
}

function legacyRuns()
{
    return ActivityLog::where('action', 'legacy.sales_imported')->orderBy('id')->get();
}

describe('a sale as recorded', function () {
    it('imports the lines with the recorded amounts, frozen names, no cash session and a legacy user', function () {
        importSales(salesDb([
            legacyLine(['folio' => '012', 'linea' => 0, 'total' => 80, 'toppings' => 'Mazapan, Kiwi']),
            legacyLine(['folio' => '012', 'linea' => 1, 'tipo' => 'Sabor', 'tam' => 'Grande', 'tipo_top' => 'sanisimos', 'total' => 120, 'toppings' => 'Sal']),
        ]))->expectsOutputToContain('Historial importado.')->assertSuccessful();

        $sale = legacySale('PAD-000012')->load('items.toppings', 'user');
        expect($sale)
            ->folio_number->toBe(12)->legacy_folio->toBe('012')->is_legacy->toBeTrue()
            ->cash_session_id->toBeNull()->branch_id->toBe($this->pad->id)
            ->business_date->toDateString()->toBe('2026-03-24')
            ->items_count->toBe(2)->subtotal->toBe('200.00')->total->toBe('200.00')
            ->discount_type->toBe(DiscountType::None)->discount_reason->toBeNull()
            ->payment_method->toBe(PaymentMethod::Cash)->cash_amount->toBe('200.00')->card_amount->toBe('0.00')
            ->status->toBe(SaleStatus::Completed)->idempotency_key->toBeNull();

        // The catalog price of Chico Endulzados is 85: the recorded 80 is kept.
        [$first, $second] = $sale->items->all();
        expect($first->only(['line_number', 'product_name', 'size_name', 'unit_price', 'extras_total', 'subtotal', 'total', 'legacy_id_ext']))->toBe([
            'line_number' => 1, 'product_name' => 'Natural', 'size_name' => 'Chico', 'unit_price' => '80.00',
            'extras_total' => '0.00', 'subtotal' => '80.00', 'total' => '80.00', 'legacy_id_ext' => '2026-03-24_012_0',
        ])
            ->and($first->topping_mode)->toBe(ToppingMode::Sweet)
            ->and($first->included_toppings)->toBe(2)
            ->and($first->toppings->map(fn ($t) => [$t->topping_name, $t->category->code, $t->kind->value])->all())->toBe([['Mazapan', 'sweet', 'included'], ['Kiwi', 'sweet', 'included']])
            ->and([$second->line_number, $second->product_name, $second->size_name, $second->total])->toBe([2, 'Sabor', 'Grande', '120.00']);

        expect($sale->user)->username->toBe('legacy.zaid')->name->toBe('Zaid (sistema anterior)')
            ->role->toBe(Role::Staff)->is_active->toBeFalse()->must_change_password->toBeTrue()
            ->and($sale->user->branches->pluck('code')->all())->toBe(['PAD'])
            ->and($this->pad->fresh()->last_folio_number)->toBe(12);
    });

    it('stores sold_at like a new sale and shows a 05:10 p.m. sale on the panel of its day', function () {
        importSales(salesDb([legacyLine(['folio' => '001', 'hora' => '05:10 p.m.', 'fecha' => '2026-03-24', 'total' => 85])]))->assertSuccessful();

        $sale = legacySale('PAD-000001');
        expect(DB::table('sales')->where('id', $sale->id)->value('sold_at'))->toBe('2026-03-24 17:10:00')
            ->and($sale->sold_at->format('Y-m-d H:i T'))->toBe('2026-03-24 17:10 CST');

        $this->actingAs(adminUser());
        $this->get(gestion('/?from=2026-03-24&to=2026-03-24'))->assertOk()
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 1 && $metrics['net']->toDecimal() === '85.00');
        $this->get(gestion('/?from=2026-03-25&to=2026-03-25'))
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 0);
    });

    it('takes the payment by card', function () {
        importSales(salesDb([legacyLine(['folio' => '003', 'pago' => 'tarjeta', 'total' => 95])]))->assertSuccessful();

        expect(legacySale('PAD-000003'))->payment_method->toBe(PaymentMethod::Card)->cash_amount->toBe('0.00')->card_amount->toBe('95.00');
    });

    it('imports "sin" with no included toppings', function () {
        importSales(salesDb([legacyLine(['folio' => '004', 'tipo_top' => 'sin', 'qty_top' => 2, 'toppings' => '', 'total' => 75])]))->assertSuccessful();

        $item = legacySale('PAD-000004')->items->sole();
        expect($item->topping_mode)->toBe(ToppingMode::None)->and($item->included_toppings)->toBe(0)->and($item->toppings)->toBeEmpty();
    });
});

describe('folios (MIG-03)', function () {
    it('keeps valid numbers, gives LEG to invalid and repeated ones (the oldest keeps it) and moves the PAD series', function () {
        importSales(salesDb([
            legacyLine(['fecha' => '2026-03-24', 'hora' => '03:00 p.m.', 'folio' => '005']),
            legacyLine(['fecha' => '2026-03-24', 'hora' => '04:00 p.m.', 'folio' => 'NaN']),
            legacyLine(['fecha' => '2026-03-24', 'hora' => '05:00 p.m.', 'folio' => '007', 'linea' => 0]),
            legacyLine(['fecha' => '2026-03-24', 'hora' => '06:00 p.m.', 'folio' => '007', 'linea' => 1, 'vendor' => 'brenda']),
            legacyLine(['fecha' => '2026-03-25', 'hora' => '01:00 p.m.', 'folio' => '005']),
            legacyLine(['fecha' => '2026-03-25', 'hora' => '02:00 p.m.', 'folio' => 'undefined']),
        ]))
            ->expectsOutputToContain('LEG-000001 ← "NaN" (folio no válido; 2026-03-24 04:00 p.m. · zaid · folio NaN)')
            ->expectsOutputToContain('LEG-000003 ← "005" (número ya usado; 2026-03-25 01:00 p.m. · zaid · folio 005)')
            ->assertSuccessful();

        expect(Sale::acrossBranches()->orderBy('sold_at')->get()->map(fn (Sale $sale) => [$sale->folio, $sale->folio_number, $sale->legacy_folio])->all())->toBe([
            ['PAD-000005', 5, '005'],
            ['LEG-000001', null, 'NaN'],
            ['PAD-000007', 7, '007'],
            ['LEG-000002', null, '007'],
            ['LEG-000003', null, '005'],
            ['LEG-000004', null, 'undefined'],
        ])
            ->and(legacySale('LEG-000002')->items->sole()->line_number)->toBe(1)
            // New sales continue after the highest kept number.
            ->and($this->pad->fresh()->last_folio_number)->toBe(7);

        expect(User::where('username', 'like', 'legacy.%')->orderBy('username')->pluck('username')->all())->toBe(['legacy.brenda', 'legacy.zaid']);
    });

    it('keeps a higher counter of PAD', function () {
        $this->pad->forceFill(['last_folio_number' => 50])->save();

        importSales(salesDb([legacyLine(['folio' => '012'])]))->assertSuccessful();

        expect($this->pad->fresh()->last_folio_number)->toBe(50);
    });

    it('aborts without writing anything when PAD already has regular sales up to the highest legacy number', function () {
        regularPadSale($this->pad, 3);

        importSales(salesDb([legacyLine(['folio' => '012'])]))
            ->expectsOutputToContain('PAD ya tiene ventas que no son del sistema anterior con folio ≤ 12 (PAD-000003)')
            ->assertFailed();

        expect(Sale::acrossBranches()->where('is_legacy', true)->count())->toBe(0)
            ->and(User::where('username', 'like', 'legacy.%')->count())->toBe(0)
            ->and($this->pad->fresh()->last_folio_number)->toBe(3)
            ->and(legacyRuns())->toBeEmpty();
    });
});

/** A regular (POS) sale of PAD with this folio number, as if the branch had already sold. */
function regularPadSale(Branch $branch, int $number): void
{
    $now = now();
    $user = User::factory()->forBranches($branch)->create();
    $session = DB::table('cash_sessions')->insertGetId(['branch_id' => $branch->id, 'scope_key' => 'branch:'.$branch->id, 'business_date' => $now->toDateString(), 'opened_by' => $user->id, 'opened_at' => $now, 'opening_float' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('sales')->insert(['branch_id' => $branch->id, 'cash_session_id' => $session, 'user_id' => $user->id, 'folio_number' => $number, 'folio' => sprintf('PAD-%06d', $number), 'business_date' => $now->toDateString(), 'sold_at' => $now, 'items_count' => 1, 'subtotal' => '85.00', 'total' => '85.00', 'payment_method' => 'cash', 'cash_amount' => '85.00', 'card_amount' => '0.00', 'created_at' => $now, 'updated_at' => $now]);
    $branch->forceFill(['last_folio_number' => $number])->save();
}

describe('amounts (MIG-08)', function () {
    it('takes percent and amount discounts prorated by line, with the import reason', function () {
        importSales(salesDb([
            legacyLine(['folio' => '020', 'linea' => 0, 'total' => 90, 'descuento_tipo' => 'porcentaje', 'descuento_valor' => 10, 'descuento_monto' => 10]),
            legacyLine(['folio' => '020', 'linea' => 1, 'total' => 45, 'descuento_tipo' => 'porcentaje', 'descuento_valor' => 10, 'descuento_monto' => 5]),
            legacyLine(['folio' => '021', 'total' => 85, 'tam' => 'Grande', 'descuento_tipo' => 'monto', 'descuento_valor' => 20, 'descuento_monto' => 20]),
        ]))->assertSuccessful();

        expect(legacySale('PAD-000020'))
            ->subtotal->toBe('150.00')->discount_total->toBe('15.00')->total->toBe('135.00')
            ->discount_type->toBe(DiscountType::Percent)->discount_value->toBe('10.00')->discount_reason->toBe('Importado del sistema anterior')
            ->and(legacySale('PAD-000020')->items->map->only(['subtotal', 'discount_amount', 'total'])->all())->toBe([
                ['subtotal' => '100.00', 'discount_amount' => '10.00', 'total' => '90.00'],
                ['subtotal' => '50.00', 'discount_amount' => '5.00', 'total' => '45.00'],
            ])
            ->and(legacySale('PAD-000021'))
            ->subtotal->toBe('105.00')->discount_total->toBe('20.00')->total->toBe('85.00')->discount_type->toBe(DiscountType::Amount)->discount_value->toBe('20.00');
    });

    it('identifies the extras by position: included, extras endulzados, extras sanísimos', function () {
        importSales(salesDb([
            legacyLine(['folio' => '030', 'tipo_top' => 'combinados', 'qty_top' => 2, 'qty_extra_dul' => 1, 'qty_extra_san' => 1, 'extra_monto' => 25, 'total' => 120,
                'toppings' => 'Mazapan, Sal, Arandanos, Arandano']),
        ]))->expectsOutputToContain('Extras identificados por posición: 1 líneas.')->assertSuccessful();

        $item = legacySale('PAD-000030')->items->sole();
        expect($item->only(['unit_price', 'extras_total', 'subtotal']))->toBe(['unit_price' => '95.00', 'extras_total' => '25.00', 'subtotal' => '120.00'])
            ->and($item->toppings->map(fn ($t) => [$t->topping_name, $t->category->code, $t->kind->value, $t->unit_price])->all())->toBe([
                ['Mazapan', 'sweet', 'included', '0.00'],
                ['Sal', 'healthy', 'included', '0.00'],
                ['Arandanos', 'sweet', 'extra', '10.00'],
                ['Arandano', 'healthy', 'extra', '15.00'],
            ]);
    });

    it('keeps the extras only in the amount when they cannot be identified, and reports it', function () {
        importSales(salesDb([legacyLine(['folio' => '031', 'qty_extra_dul' => 2, 'extra_monto' => 20, 'total' => 105, 'toppings' => 'Mazapan'])]))
            ->expectsOutputToContain('2026-03-24_031_0: 1 toppings para 2 extras de $20.00; todos como incluidos, los extras solo en el importe.')
            ->assertSuccessful();

        $item = legacySale('PAD-000031')->items->sole();
        expect($item->extras_total)->toBe('20.00')->and($item->unit_price)->toBe('85.00')
            ->and($item->toppings->map(fn ($t) => [$t->topping_name, $t->kind->value])->all())->toBe([['Mazapan', 'included']]);
    });
});

describe('catalog mapping (MIG-08)', function () {
    it('maps by normalized name, also inactive, not sold in PAD or without "Se vende"', function () {
        // As in production: the Cono only in Reforma and inactive, Cono Sanísimos/Mixto no longer sold,
        // Arandano and Uva deactivated, and a deactivated product.
        $cono = Size::where('name', 'Cono')->sole();
        $cono->forceFill(['is_active' => false, 'all_branches' => false])->save();
        $cono->branches()->sync([$this->ref->id]);
        SizePrice::where('size_id', $cono->id)->whereIn('topping_mode', [ToppingMode::Healthy, ToppingMode::Mixed])->delete();
        Topping::whereIn('name', ['Arandano', 'Uva'])->update(['is_active' => false]);
        Product::where('name', 'Sabor')->update(['is_active' => false]);

        importSales(salesDb([
            legacyLine(['folio' => '040', 'tipo' => 'sabor', 'tam' => 'CONO', 'tipo_top' => 'sanisimos', 'total' => 70, 'toppings' => 'Arandano, uva']),
        ]))->expectsOutputToContain('Sin mapear: ninguno.')->assertSuccessful();

        $item = legacySale('PAD-000040')->items->sole();
        expect([$item->product_name, $item->size_name, $item->size_id, $item->topping_mode])->toBe(['Sabor', 'Cono', $cono->id, ToppingMode::Healthy])
            ->and($item->toppings->map(fn ($t) => [$t->topping_name, $t->topping_id !== null])->all())->toBe([['Arandano', true], ['Uva', true]]);
    });

    it('imports a topping that is not in the catalog with its frozen name only, and reports it', function () {
        importSales(salesDb([legacyLine(['folio' => '041', 'toppings' => 'Mazapan, Chispas de colores'])]))
            ->expectsOutputToContain('2026-03-24_041_0: topping "Chispas de colores" no existe en el catálogo; se importa solo con el nombre.')
            ->assertSuccessful();

        $topping = legacySale('PAD-000041')->items->sole()->toppings->firstWhere('topping_name', 'Chispas de colores');
        expect($topping->topping_id)->toBeNull()->and($topping->category->code)->toBe('sweet');
    });

    it('aborts when a size, product or mode is not in the catalog, telling to import the catalog first', function (array $line, string $message) {
        importSales(salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => '002', ...$line])]))
            ->expectsOutputToContain($message)
            ->expectsOutputToContain('importa primero el catálogo de esta misma copia (buza:import-legacy-catalog)')
            ->assertFailed();

        expect(Sale::acrossBranches()->count())->toBe(0)->and(legacyRuns())->toBeEmpty();
    })->with([
        'size' => [['tam' => 'litro'], 'tamaño "litro" no existe en el catálogo (bloquea la importación)'],
        'product' => [['tipo' => 'Mango'], 'producto "Mango" no existe en el catálogo (bloquea la importación)'],
        'mode' => [['tipo_top' => 'triple'], 'modalidad "triple" no existe en el catálogo (bloquea la importación)'],
    ]);

    it('aborts on a row that cannot be read as recorded', function () {
        importSales(salesDb([legacyLine(['folio' => '001', 'hora' => '13:00 p.m.'])]))
            ->expectsOutputToContain('2026-03-24_001_0: fecha u hora no válidas (2026-03-24 13:00 p.m.).')
            ->assertFailed();

        expect(Sale::acrossBranches()->count())->toBe(0);
    });
});

describe('idempotent and incremental (MIG-01)', function () {
    it('does not duplicate anything when run again', function () {
        $path = salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => 'NaN', 'hora' => '06:00 p.m.'])]);

        importSales($path)->assertSuccessful();
        importSales($path)->expectsOutputToContain('Importadas: 0 ventas, 0 líneas. Ya importadas: 2 ventas.')->assertSuccessful();

        expect(Sale::acrossBranches()->count())->toBe(2)
            ->and(SaleItem::count())->toBe(2)
            ->and(User::where('username', 'like', 'legacy.%')->count())->toBe(1)
            ->and(legacyRuns()->pluck('properties')->map(fn ($p) => [$p['import_type'], $p['sales_imported'], $p['already_imported']])->all())
            ->toBe([['initial', 2, 0], ['incremental', 0, 2]]);
    });

    it('imports only what is new from a newer copy, continuing the LEG numbering', function () {
        $old = [legacyLine(['folio' => '001']), legacyLine(['folio' => 'NaN', 'hora' => '06:00 p.m.'])];
        importSales(salesDb($old))->assertSuccessful();

        importSales(salesDb([
            ...$old,
            legacyLine(['folio' => '002', 'fecha' => '2026-03-25']),
            legacyLine(['folio' => 'undefined', 'fecha' => '2026-03-25', 'hora' => '07:00 p.m.']),
            legacyLine(['folio' => '001', 'fecha' => '2026-03-26']),
        ]))->expectsOutputToContain('Importadas: 3 ventas, 3 líneas. Ya importadas: 2 ventas.')->assertSuccessful();

        expect(Sale::acrossBranches()->orderBy('id')->pluck('folio')->all())->toBe(['PAD-000001', 'LEG-000001', 'PAD-000002', 'LEG-000002', 'LEG-000003'])
            ->and($this->pad->fresh()->last_folio_number)->toBe(2);
    });

    it('reports an imported row that changed in the source and does not touch it', function () {
        importSales(salesDb([legacyLine(['folio' => '001', 'total' => 85])]))->assertSuccessful();

        importSales(salesDb([legacyLine(['folio' => '001', 'total' => 95])]))
            ->expectsOutputToContain('2026-03-24_001_0: cambió en el origen después de importarse; no se tocó.')
            ->assertSuccessful();

        expect(legacySale('PAD-000001')->total)->toBe('85.00');
    });

    it('reports a new line of a sale already imported and does not add it', function () {
        importSales(salesDb([legacyLine(['folio' => '001'])]))->assertSuccessful();

        importSales(salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => '001', 'linea' => 1])]))
            ->expectsOutputToContain('líneas nuevas en el origen (2026-03-24_001_1); no se tocaron.')
            ->assertSuccessful();

        expect(legacySale('PAD-000001')->items)->toHaveCount(1)->and(SaleItem::count())->toBe(1);
    });
});

describe('all or nothing', function () {
    it('rolls everything back when the reconciliation does not add up', function () {
        // A sale whose stored amounts change on the way (still valid for the CHECKs).
        Sale::created(function (Sale $sale) {
            if ($sale->folio === 'PAD-000002') {
                DB::table('sales')->where('id', $sale->id)->update(['subtotal' => '86.00', 'total' => '86.00', 'cash_amount' => '86.00']);
            }
        });

        importSales(salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => '002', 'hora' => '06:00 p.m.'])]))
            ->expectsOutputToContain('La conciliación no cuadra en 2026-03: origen 2 ventas / $170.00, importado 2 ventas / $171.00. No se importó nada.')
            ->assertFailed();

        expect(Sale::acrossBranches()->count())->toBe(0)
            ->and(User::where('username', 'like', 'legacy.%')->count())->toBe(0)
            ->and($this->pad->fresh()->last_folio_number)->toBe(0)
            ->and(legacyRuns())->toBeEmpty();
    });

    it('analyses everything with --dry-run without writing, and removes its copy', function () {
        $path = salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => 'NaN', 'hora' => '06:00 p.m.'])]);
        $hash = hash_file('sha256', $path);

        importSales($path, ['--dry-run' => true])
            ->expectsOutputToContain('Análisis (--dry-run, no se escribió nada).')
            ->expectsOutputToContain('A importar: 2 ventas, 2 líneas.')
            ->expectsOutputToContain('Usuarios a crear: 1')
            ->assertSuccessful();

        expect(Sale::acrossBranches()->count())->toBe(0)
            ->and(User::where('username', 'like', 'legacy.%')->count())->toBe(0)
            ->and(legacyRuns())->toBeEmpty()
            ->and(hash_file('sha256', $path))->toBe($hash)
            ->and(File::glob(storage_path('app/legacy/import-*.db')))->toBe([]);
    });

    it('leaves the source untouched and removes its copy after a real run', function () {
        $path = salesDb([legacyLine(['folio' => '001'])]);
        $hash = hash_file('sha256', $path);

        importSales($path)->assertSuccessful();

        expect(hash_file('sha256', $path))->toBe($hash)->and(File::glob(storage_path('app/legacy/import-*.db')))->toBe([]);
    });
});

describe('activity log (BIT-01)', function () {
    it('records one entry per run with the counts, the source sha256 and the import type', function () {
        $path = salesDb([legacyLine(['folio' => '001']), legacyLine(['folio' => '001', 'linea' => 1]), legacyLine(['folio' => 'NaN', 'hora' => '06:00 p.m.'])]);

        importSales($path)->assertSuccessful();

        $log = legacyRuns()->sole();
        expect($log->user_id)->toBeNull()
            ->and($log->branch_id)->toBe($this->pad->id)
            ->and($log->subject_type)->toBeNull()
            ->and($log->properties)->toMatchArray([
                'source_sha256' => hash_file('sha256', $path),
                'import_type' => 'initial',
                'source_rows' => 3,
                'sales_imported' => 2,
                'lines_imported' => 3,
                'folios_kept' => 1,
                'folios_leg' => 1,
                'users_created' => ['legacy.zaid'],
                'net_total' => '255.00',
                'last_folio_number' => 1,
            ]);
    });
});

describe('legacy usernames (MIG-05)', function () {
    it('reserves legacy.* in the users module and in buza:create-admin', function () {
        $this->actingAs(adminUser())->post(gestion('/admin/usuarios'), [
            'name' => 'Ana', 'username' => 'legacy.ana', 'email' => '', 'role' => 'staff', 'branch_ids' => [$this->pad->id],
        ])->assertSessionHasErrors(['username' => 'Los usuarios que empiezan con "legacy." están reservados para el historial del sistema anterior.']);

        $this->artisan('buza:create-admin', ['username' => 'legacy.duena', '--name' => 'Dueña', '--email' => ''])
            ->expectsOutputToContain('reservados para el historial del sistema anterior')
            ->assertFailed();
    });

    it('lets an admin edit a legacy user keeping its username', function () {
        importSales(salesDb([legacyLine(['folio' => '001'])]))->assertSuccessful();
        $legacy = User::where('username', 'legacy.zaid')->sole();

        $this->actingAs(adminUser())->put(gestion("/admin/usuarios/{$legacy->id}"), [
            'name' => 'Zaid (anterior)', 'username' => 'legacy.zaid', 'email' => '', 'role' => 'staff', 'branch_ids' => [$this->pad->id],
        ])->assertSessionHasNoErrors();

        expect($legacy->fresh()->name)->toBe('Zaid (anterior)');
    });
});

describe('cash sessions (MIG-06)', function () {
    it('allows a sale without cash session only if it is legacy', function () {
        $now = now();
        $user = User::factory()->forBranches($this->pad)->create();
        $row = ['branch_id' => $this->pad->id, 'cash_session_id' => null, 'user_id' => $user->id, 'folio' => 'PAD-000099', 'folio_number' => 99, 'business_date' => $now->toDateString(), 'sold_at' => $now, 'items_count' => 1, 'subtotal' => '85.00', 'total' => '85.00', 'payment_method' => 'cash', 'cash_amount' => '85.00', 'card_amount' => '0.00', 'created_at' => $now, 'updated_at' => $now];

        expect(fn () => DB::table('sales')->insert($row))->toThrow(QueryException::class);

        DB::table('sales')->insert([...$row, 'is_legacy' => true]);
        expect(Sale::acrossBranches()->where('folio', 'PAD-000099')->exists())->toBeTrue();
    });
});

describe('reports (REP-06)', function () {
    beforeEach(function () {
        importSales(salesDb([legacyLine(['folio' => '001', 'fecha' => '2026-03-24', 'total' => 85, 'toppings' => 'Mazapan'])]))->assertSuccessful();
        $this->admin = adminUser();
        $this->actingAs($this->admin);
    });

    it('includes legacy sales on the panel by default and leaves them out when unchecked', function () {
        $this->get(gestion('/?from=2026-03-24&to=2026-03-24'))
            ->assertSee('Incluir ventas legacy')
            ->assertSee('name="include_legacy" value="1" checked', false)
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 1);

        $this->get(gestion('/?from=2026-03-24&to=2026-03-24&include_legacy=0'))
            ->assertDontSee('name="include_legacy" value="1" checked', false)
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 0);
    });

    it('filters the product mix and keeps the filter in the report links', function () {
        $from = CarbonImmutable::parse('2026-03-24');

        expect(app(ProductMixReport::class)->build($from, $from)['products'][0]['count'] ?? null)->toBe(1)
            ->and(app(ProductMixReport::class)->build($from, $from, includeLegacy: false)['products'])->toBe([]);

        $this->get(gestion('/admin/reportes/productos?from=2026-03-24&to=2026-03-24&include_legacy=0'))->assertOk()->assertSee('Incluir ventas legacy');
        $this->get(gestion('/admin/reportes?from=2026-03-24&to=2026-03-24&include_legacy=0'))
            ->assertSee('tipo=ventas', false)->assertSee('include_legacy=0', false);
    });

    it('marks legacy sales in the CSV and leaves them out when asked', function () {
        $rows = fn (array $query) => array_map(str_getcsv(...), array_values(array_filter(explode("\n", substr(
            $this->get(gestion('/admin/reportes/exportar?'.http_build_query($query)))->streamedContent(), 3,
        )))));

        $sales = $rows(['tipo' => 'ventas', 'from' => '2026-03-24', 'to' => '2026-03-24']);
        $days = $rows(['tipo' => 'dias', 'from' => '2026-03-24', 'to' => '2026-03-24']);

        expect(end($sales[0]))->toBe('Legacy')->and(end($sales[1]))->toBe('Sí')->and($sales[1][3])->toBe('PAD-000001')
            ->and(end($days[0]))->toBe('Órdenes legacy')->and(end($days[1]))->toBe('1')
            ->and($rows(['tipo' => 'ventas', 'from' => '2026-03-24', 'to' => '2026-03-24', 'include_legacy' => 0]))->toHaveCount(1);
    });
});

describe('read only (MIG-04)', function () {
    beforeEach(function () {
        importSales(salesDb([legacyLine(['folio' => '001'])]))->assertSuccessful();
        $this->sale = legacySale('PAD-000001');
    });

    it('shows legacy sales in Ventas, marked and filterable, without void nor reprint', function () {
        $this->actingAs(adminUser());

        $this->get(gestion('/admin/ventas?from=2026-03-24&to=2026-03-24'))->assertSee('PAD-000001')->assertSee('Legacy');
        $this->get(gestion('/admin/ventas?from=2026-03-24&to=2026-03-24&include_legacy=0'))->assertDontSee('PAD-000001');

        $response = $this->get(gestion("/admin/ventas/{$this->sale->id}"))->assertOk()
            ->assertSee('Venta del sistema anterior (folio original: 001)')
            ->assertDontSee(route('admin.sales.void', $this->sale), false)
            ->assertDontSee('Reimprimir')
            ->assertDontSee('Ver corte');
        expectNoInlineCode($response->getContent());
    });

    it('rejects voiding or printing a legacy sale on the server', function () {
        $this->actingAs(adminUser());

        $this->post(gestion("/admin/ventas/{$this->sale->id}/anular"), ['void_reason' => 'prueba'])
            ->assertSessionHasErrors(['void_reason' => 'Una venta del sistema anterior no se puede anular.']);
        $this->get(gestion("/admin/ventas/{$this->sale->id}/ticket"))->assertForbidden();
        $this->postJson(gestion("/admin/ventas/{$this->sale->id}/impresiones"), ['job' => 'reprint', 'driver' => 'browser'])->assertForbidden();

        expect($this->sale->fresh()->status)->toBe(SaleStatus::Completed);
    });

    it('never shows a legacy sale in the POS', function () {
        $staff = User::factory()->forBranches($this->pad)->create();

        $this->actingAs($staff)->get(gestion("/ventas/{$this->sale->id}"))->assertNotFound();
        $this->actingAs($staff)->get(gestion("/ventas/{$this->sale->id}/ticket"))->assertNotFound();
    });
});
