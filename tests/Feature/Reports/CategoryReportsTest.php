<?php

use App\Services\Reports\ProductMixReport;
use App\Services\Reports\SalesReport;

/*
 * P-42: reports with categories. Helados still counted apart; pieces per
 * category; average per order (net ÷ orders) and per ice cream (net of the
 * ice cream lines ÷ ice creams); CSV with fixed lines.
 *
 * Sales: A = Grande none 80 + 2 Brownies 70 = 150; B = 3 Americanos 90 with
 * discount 10 (prorated whole pesos: all on the only line) = 80.
 * Orders 2, ice creams 1, other pieces 5, net 230, ice cream net 80.
 */

beforeEach(function () {
    $this->pos = posSetup();
    openCash($this->pos->staff, $this->pos->branch);
    $brownie = fixedProduct('Brownie', '35.00');
    $coffee = fixedProduct('Americano', '30.00', 'Cafetería');

    sell($this->pos, [posLine($this->pos), fixedSaleLine($brownie, 2)]);
    sell($this->pos, [fixedSaleLine($coffee, 3)], 'cash', ['discount_type' => 'amount', 'discount_value' => '10', 'discount_reason' => 'Cliente frecuente']);

    $this->today = now()->startOfDay()->toImmutable();
    $this->actingAs(adminUser());
});

/** CSV rows of the export (without the BOM). */
function categoryCsv(array $query): array
{
    $body = test()->get(gestion('/admin/reportes/exportar?'.http_build_query($query)))->assertOk()->streamedContent();

    return array_values(array_map(str_getcsv(...), array_filter(explode("\n", substr($body, 3)), fn (string $line) => $line !== '')));
}

it('counts ice creams and other pieces apart, with the averages', function () {
    $report = app(SalesReport::class)->build($this->today, $this->today);
    $metrics = $report['metrics'];

    expect($metrics['sales'])->toBe(2)->and($metrics['items'])->toBe(1)->and($metrics['other_items'])->toBe(5)
        ->and($metrics['net']->toDecimal())->toBe('230.00')
        ->and($metrics['average']->toDecimal())->toBe('115.00')
        ->and($metrics['average_item']->toDecimal())->toBe('80.00')
        ->and(collect($report['categories'])->map(fn ($row) => [$row['name'], $row['pieces'], $row['total']->toDecimal()])->all())->toBe([
            ['Cafetería', 3, '80.00'], ['Panadería', 2, '70.00'], ['Helados', 1, '80.00'],
        ]);
});

it('shows the categories on the dashboard', function () {
    $response = $this->get(gestion('/'))->assertOk()
        ->assertSee('Otras piezas')->assertSee('Por categoría')->assertSee('Panadería')->assertSee('2 piezas');

    expectNoInlineCode($response->getContent());
});

it('distributes by category and product; sizes and modes are ice cream only', function () {
    $report = app(ProductMixReport::class)->build($this->today, $this->today);

    expect($report['pieces'])->toBe(6)->and($report['items'])->toBe(1)
        ->and(collect($report['product_categories'])->map(fn ($row) => [$row['name'], $row['count'], $row['percent']])->all())->toBe([
            ['Cafetería', 3, 50], ['Panadería', 2, 33], ['Helados', 1, 17],
        ])
        ->and(collect($report['products'])->map(fn ($row) => [$row['category'], $row['name'], $row['count']])->all())->toBe([
            ['Cafetería', 'Americano', 3], ['Panadería', 'Brownie', 2], ['Helados', 'Natural', 1],
        ])
        ->and(collect($report['sizes'])->map(fn ($row) => [$row['name'], $row['count'], $row['percent']])->all())->toBe([['Grande', 1, 100]])
        ->and(collect($report['modes'])->pluck('name')->all())->toBe(['Sin toppings']);

    $response = $this->get(gestion('/admin/reportes/productos'))->assertOk()
        ->assertSee('Por categoría')->assertSee('Helados por tamaño')->assertSee('6</span> piezas', false);
    expectNoInlineCode($response->getContent());
});

it('exports fixed lines in the CSV', function () {
    $rows = categoryCsv(['tipo' => 'ventas', 'from' => $this->today->toDateString(), 'to' => $this->today->toDateString()]);
    $days = categoryCsv(['tipo' => 'dias', 'from' => $this->today->toDateString(), 'to' => $this->today->toDateString()]);

    expect(array_column(array_slice($rows, 1), 8))->toBe(['Natural Grande Sin toppings | 2 x Brownie', '3 x Americano'])
        ->and(array_column(array_slice($rows, 1), 5))->toBe(['1', '0'])
        ->and(array_column(array_slice($rows, 1), 6))->toBe(['2', '3'])
        ->and(array_slice($days[1], 2, 4))->toBe(['2', '1', '5', '0']);
});
