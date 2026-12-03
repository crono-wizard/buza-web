<?php

use App\Enums\ToppingMode;
use App\Models\Branch;
use App\Models\BranchSizePrice;
use App\Models\Product;
use App\Models\Size;
use App\Models\Topping;
use App\Models\ToppingCategory;
use Illuminate\Support\Facades\File;

/*
 * buza:import-legacy-catalog: legacy catalog → sizes, base prices, extras,
 * toppings (duplicates merged) and products. Reads a copy, read-only; idempotent.
 */

/**
 * A legacy-like buza.db in storage/framework/testing (the legacy schema, without
 * its CHECKs so broken rows can be tested).
 *
 * @param  array{tamanos?: list<array>, precios_tam?: list<array>, toppings?: list<array>, config?: array<string, string>, ventas?: list<array>}  $data
 */
function legacyDb(array $data = []): string
{
    $path = storage_path('framework/testing/legacy-'.bin2hex(random_bytes(4)).'.db');
    File::ensureDirectoryExists(dirname($path));

    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('CREATE TABLE tamanos (id INTEGER PRIMARY KEY, nombre TEXT, precio_base REAL, orden INTEGER DEFAULT 0, activo INTEGER DEFAULT 1)');
    $pdo->exec('CREATE TABLE precios_tam (id INTEGER PRIMARY KEY, tamano_id INTEGER, categoria TEXT, precio REAL, incluidos INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE toppings (id INTEGER PRIMARY KEY, nombre TEXT, categoria TEXT, activo INTEGER DEFAULT 1)');
    $pdo->exec('CREATE TABLE config (clave TEXT PRIMARY KEY, valor TEXT)');
    $pdo->exec('CREATE TABLE ventas (id INTEGER PRIMARY KEY, tipo TEXT, tam TEXT)');

    $data += [
        'tamanos' => [
            [1, 'Chico', 75, 1, 1],
            [2, 'Grande', 80, 2, 1],
        ],
        'precios_tam' => [
            [1, 'endulzados', 85, 2], [1, 'sanisimos', 95, 2], [1, 'combinados', 95, 2],
            [2, 'endulzados', 105, 3], [2, 'sanisimos', 115, 2], [2, 'combinados', 115, 2],
        ],
        'toppings' => [
            ['Sal', 'sanisimos', 1],
            ['Kiwi', 'sanisimos', 1],
            ['Mazapan', 'endulzados', 1],
            ['Kiwi', 'endulzados', 1],
            ['Arandano', 'sanisimos', 1],
            ['Arandanos', 'endulzados', 1],
        ],
        'config' => ['ultimo_folio' => '10', 'extra_dul' => '10', 'extra_san' => '15'],
        'ventas' => [['Natural', 'Chico'], ['Sabor', 'Grande'], ['Combinado', 'Chico']],
    ];

    $insert = fn (string $sql, array $rows) => array_map(fn ($row) => $pdo->prepare($sql)->execute($row), $rows);
    $insert('INSERT INTO tamanos (id, nombre, precio_base, orden, activo) VALUES (?, ?, ?, ?, ?)', $data['tamanos']);
    $insert('INSERT INTO precios_tam (tamano_id, categoria, precio, incluidos) VALUES (?, ?, ?, ?)', $data['precios_tam']);
    $insert('INSERT INTO toppings (nombre, categoria, activo) VALUES (?, ?, ?)', $data['toppings']);
    $insert('INSERT INTO config (clave, valor) VALUES (?, ?)', array_map(null, array_keys($data['config']), array_values($data['config'])));
    $insert('INSERT INTO ventas (tipo, tam) VALUES (?, ?)', $data['ventas']);

    return $path;
}

function importCatalog(string $path)
{
    return test()->artisan('buza:import-legacy-catalog', ['path' => $path, '--force' => true]);
}

afterEach(function () {
    File::delete(File::glob(storage_path('framework/testing/legacy-*.db')));
});

it('imports sizes, prices, extras, toppings and products', function () {
    importCatalog(legacyDb())
        ->expectsOutput('Catálogo importado.')
        ->expectsOutput('Tamaños: 2 nuevos, 0 actualizados; 8 precios base.')
        ->expectsOutput('Extras: Endulzados $10.00, Sanísimos $15.00.')
        ->expectsOutput('Toppings: 5 nuevos, 0 actualizados.')
        ->expectsOutput('Productos: 3 nuevos, 0 ya existían.')
        ->expectsOutput('  - Kiwi (2 filas → Endulzados y Sanísimos)')
        ->expectsOutput('  - Arandano / Arandanos')
        ->expectsOutput('No se pudo mapear: ninguno.')
        ->assertSuccessful();

    $chico = Size::where('name', 'Chico')->sole()->load('prices');
    $grande = Size::where('name', 'Grande')->sole()->load('prices');

    expect($chico->sort_order)->toBe(1)
        ->and($chico->priceFor(ToppingMode::None))->price->toBe('75.00')->included_toppings->toBe(0)
        ->and($chico->priceFor(ToppingMode::Sweet))->price->toBe('85.00')->included_toppings->toBe(2)
        ->and($chico->priceFor(ToppingMode::Healthy)->price)->toBe('95.00')
        ->and($chico->priceFor(ToppingMode::Mixed))->price->toBe('95.00')->included_toppings->toBe(2)
        ->and($grande->priceFor(ToppingMode::None)->price)->toBe('80.00')
        ->and($grande->priceFor(ToppingMode::Sweet))->price->toBe('105.00')->included_toppings->toBe(3)
        ->and($grande->priceFor(ToppingMode::Mixed)->price)->toBe('115.00')
        ->and(ToppingCategory::where('code', 'sweet')->sole()->extra_price)->toBe('10.00')
        ->and(ToppingCategory::where('code', 'healthy')->sole()->extra_price)->toBe('15.00')
        ->and(Topping::ordered()->pluck('name')->all())->toBe(['Sal', 'Kiwi', 'Mazapan', 'Arandano', 'Arandanos'])
        ->and(Topping::where('name', 'Kiwi')->sole()->categories()->ordered()->pluck('code')->all())->toBe(['sweet', 'healthy'])
        ->and(Topping::where('name', 'Sal')->sole()->categories()->pluck('code')->all())->toBe(['healthy'])
        ->and(Product::ordered()->pluck('name')->all())->toBe(['Natural', 'Sabor', 'Combinado']);
});

it('is idempotent and updates changed values', function () {
    importCatalog(legacyDb())->assertSuccessful();

    importCatalog(legacyDb([
        'precios_tam' => [
            [1, 'endulzados', 90, 2], [1, 'sanisimos', 95, 2], [1, 'combinados', 95, 2],
            [2, 'endulzados', 105, 3], [2, 'sanisimos', 115, 2], [2, 'combinados', 115, 2],
        ],
        'config' => ['extra_dul' => '12.5', 'extra_san' => '15'],
    ]))
        ->expectsOutput('Tamaños: 0 nuevos, 2 actualizados; 8 precios base.')
        ->expectsOutput('Toppings: 0 nuevos, 5 actualizados.')
        ->expectsOutput('Productos: 0 nuevos, 3 ya existían.')
        ->assertSuccessful();

    expect(Size::count())->toBe(2)
        ->and(Topping::count())->toBe(5)
        ->and(Product::count())->toBe(3)
        ->and(Size::where('name', 'Chico')->sole()->load('prices')->priceFor(ToppingMode::Sweet)->price)->toBe('90.00')
        ->and(ToppingCategory::where('code', 'sweet')->sole()->extra_price)->toBe('12.50');
});

it('matches existing names ignoring case and accents and keeps their spelling', function () {
    toppingCategories();
    Topping::factory()->inCategories('sweet')->create(['name' => 'Mazapán', 'sort_order' => 30]);
    Size::factory()->withPrices()->create(['name' => 'CHICO']);

    importCatalog(legacyDb())->assertSuccessful();

    expect(Topping::where('name', 'Mazapán')->sole()->sort_order)->toBe(30)
        ->and(Topping::count())->toBe(5)
        ->and(Size::pluck('name')->sort()->values()->all())->toBe(['CHICO', 'Grande']);
});

it('keeps a topping active if any of its legacy rows is active, and mirrors deactivations', function () {
    importCatalog(legacyDb(['toppings' => [
        ['Kiwi', 'sanisimos', 0], ['Kiwi', 'endulzados', 1],
        ['Sal', 'sanisimos', 0],
    ]]))->assertSuccessful();

    expect(Topping::where('name', 'Kiwi')->sole()->is_active)->toBeTrue()
        ->and(Topping::where('name', 'Sal')->sole()->is_active)->toBeFalse();
});

it('does not touch branch overrides', function () {
    importCatalog(legacyDb())->assertSuccessful();
    $price = Size::where('name', 'Chico')->sole()->load('prices')->priceFor(ToppingMode::Sweet);
    BranchSizePrice::create(['branch_id' => Branch::factory()->create()->id, 'size_price_id' => $price->id, 'price' => '99.00']);

    importCatalog(legacyDb())->assertSuccessful();

    expect(BranchSizePrice::sole()->price)->toBe('99.00');
});

it('reports what it cannot map', function () {
    importCatalog(legacyDb([
        'tamanos' => [[1, 'Chico', 75, 1, 1], [2, '', 80, 2, 1], [3, 'Mini', -5, 3, 1]],
        'precios_tam' => [[1, 'endulzados', 85, 2], [1, 'sanisimos', 95, 2], [1, 'especial', 99, 1], [9, 'endulzados', 50, 1]],
        'toppings' => [['Sal', 'sanisimos', 1], ['Chile', 'picantes', 1], ['', 'endulzados', 1]],
        'config' => ['extra_dul' => 'diez', 'extra_san' => '15'],
        'ventas' => [['Natural', 'Chico'], ['Frappé', 'Chico'], ['Sabor', 'Jumbo'], ['Sabor', 'Jumbo']],
    ]))
        ->expectsOutput('Tamaños: 1 nuevos, 0 actualizados; 4 precios base.')
        ->expectsOutputToContain("Tamaño #2 '': nombre o precio base no válido")
        ->expectsOutputToContain("Tamaño #3 'Mini': nombre o precio base no válido")
        ->expectsOutputToContain("Precio de Chico 'especial'")
        ->expectsOutputToContain('Chico no tiene precio \'Mixto\' en el sistema anterior: se creó con $75.00 y 0 incluidos')
        ->expectsOutputToContain('precios_tam con tamano_id 9 sin tamaño')
        ->expectsOutputToContain("Topping #2 'Chile' (picantes)")
        ->expectsOutputToContain('Precio de extra Endulzados: config.extra_dul')
        ->expectsOutputToContain("Tipo de helado 'Frappé' en 1 líneas")
        ->expectsOutputToContain("Tamaño 'Jumbo' en 2 líneas")
        ->assertSuccessful();

    expect(Size::pluck('name')->all())->toBe(['Chico'])
        ->and(Size::sole()->load('prices')->priceFor(ToppingMode::Mixed))->price->toBe('75.00')->included_toppings->toBe(0)
        ->and(Topping::pluck('name')->all())->toBe(['Sal'])
        ->and(ToppingCategory::where('code', 'sweet')->sole()->extra_price)->toBe('10.00');
});

it('rounds legacy REAL amounts to cents once', function () {
    importCatalog(legacyDb([
        'tamanos' => [[1, 'Chico', 75.499999999, 1, 1]],
        'precios_tam' => [[1, 'endulzados', 85.1, 2], [1, 'sanisimos', 95.005, 2], [1, 'combinados', 95, 2]],
    ]))->assertSuccessful();

    $chico = Size::sole()->load('prices');
    expect($chico->priceFor(ToppingMode::None)->price)->toBe('75.50')
        ->and($chico->priceFor(ToppingMode::Sweet)->price)->toBe('85.10');
});

it('reads a copy and never changes the given file', function () {
    $path = legacyDb();
    $hash = hash_file('sha256', $path);
    $before = File::glob(storage_path('app/legacy/import-*.db'));

    importCatalog($path)->assertSuccessful();

    expect(hash_file('sha256', $path))->toBe($hash)
        ->and(File::glob(storage_path('app/legacy/import-*.db')))->toBe($before);
});

it('fails without changes on a missing file, a non-SQLite file or another database', function (Closure $path, string $message) {
    importCatalog($path())->expectsOutputToContain($message)->assertFailed();

    expect(Size::count())->toBe(0)->and(Topping::count())->toBe(0);
})->with([
    'missing' => [fn () => '/no/existe/buza.db', 'No se encontró'],
    'not sqlite' => [function () {
        $path = storage_path('framework/testing/legacy-text.db');
        File::put($path, 'esto no es sqlite');

        return $path;
    }, 'no es una base SQLite'],
    'other database' => [function () {
        $path = storage_path('framework/testing/legacy-empty.db');
        (new PDO('sqlite:'.$path))->exec('CREATE TABLE otra (id INTEGER)');

        return $path;
    }, 'faltan las tablas tamanos, precios_tam, toppings, config'],
]);

it('asks for confirmation', function () {
    $this->artisan('buza:import-legacy-catalog', ['path' => legacyDb()])
        ->expectsConfirmation('Se importará el catálogo de '.File::glob(storage_path('framework/testing/legacy-*.db'))[0].'. Los precios base se reemplazan por los del sistema anterior. ¿Continuar?', 'no')
        ->expectsOutput('No se hizo nada.')
        ->assertFailed();

    expect(Size::count())->toBe(0);
});
