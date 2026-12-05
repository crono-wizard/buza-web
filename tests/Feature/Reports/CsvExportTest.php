<?php

use App\Services\Reports\SalesCsvExporter;
use Illuminate\Support\Facades\DB;

/*
 * REP-07: CSV of detailed sales and of the summary per day: BOM, exact rows,
 * no voided sales, formula escaping on text only, branch filter, a year of
 * sales streamed in chunks, admin-only.
 */

beforeEach(function () {
    $this->sales = reportSales();
    $this->admin = adminUser();
    $this->today = now()->toDateString();
});

/** Downloads a CSV and returns [response, raw body, rows]. */
function downloadCsv(array $query): array
{
    $response = test()->actingAs(test()->admin)->get(gestion('/admin/reportes/exportar?'.http_build_query($query)));
    $response->assertOk();
    $body = $response->streamedContent();
    $lines = array_filter(explode("\n", substr($body, 3)), fn (string $line) => $line !== '');

    return [$response, $body, array_values(array_map(str_getcsv(...), $lines))];
}

it('exports the completed sales of all branches, one row per sale, with a BOM for Excel', function () {
    [$response, $body, $rows] = downloadCsv(['tipo' => 'ventas', 'from' => $this->today, 'to' => $this->today]);

    expect(substr($body, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toContain("ventas-todas-{$this->today}-a-{$this->today}.csv")
        ->and($rows[0])->toBe(['Fecha', 'Hora', 'Sucursal', 'Folio', 'Atendió', 'Helados', 'Otras piezas', 'Toppings sueltos', 'Detalle', 'Subtotal', 'Descuento',
            'Tipo de descuento', 'Motivo del descuento', 'Total', 'Pago', 'Efectivo', 'Tarjeta', 'Manual', 'Legacy'])
        ->and(count($rows))->toBe(5)
        ->and(array_column($rows, 3))->not->toContain($this->sales->d->folio);

    $c = collect($rows)->firstWhere(3, $this->sales->c->folio);
    expect($c)->toBe([
        $this->today, $this->sales->c->sold_at->format('H:i'), 'Pádel', $this->sales->c->folio, 'Cajera Ana', '2', '0', '0',
        'Natural Grande Sanísimos: Granola, Fresa; extra: Granola | Natural Grande Sin toppings',
        '210.00', '10.00', 'Monto', 'Cumpleaños', '200.00', 'Efectivo', '200.00', '0.00', 'No', 'No',
    ]);

    $b = collect($rows)->firstWhere(3, $this->sales->b->folio);
    expect($b[8])->toBe('Natural Grande Endulzados: Nuez, Fresa; extra: Nuez')
        ->and([$b[13], $b[14], $b[15], $b[16]])->toBe(['115.00', 'Tarjeta', '0.00', '115.00']);
});

it('exports the summary per day, also days without sales', function () {
    $yesterday = now()->subDay()->toDateString();

    [$response, , $rows] = downloadCsv(['tipo' => 'dias', 'from' => $yesterday, 'to' => $this->today]);

    expect($response->headers->get('Content-Disposition'))->toContain("dias-todas-{$yesterday}-a-{$this->today}.csv")
        ->and($rows)->toBe([
            ['Fecha', 'Sucursal', 'Órdenes', 'Helados', 'Otras piezas', 'Toppings sueltos', 'Bruto', 'Descuentos', 'Neto', 'Efectivo', 'Tarjeta', 'Extras', 'Órdenes legacy'],
            [$yesterday, 'Todas', '0', '0', '0', '0', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0'],
            [$this->today, 'Todas', '4', '5', '0', '0', '520.00', '15.00', '505.00', '390.00', '115.00', '25.00', '0'],
        ]);
});

it('filters by branch', function () {
    $ref = $this->sales->ref;

    [$response, , $rows] = downloadCsv(['tipo' => 'ventas', 'from' => $this->today, 'to' => $this->today, 'branch_id' => $ref->id]);
    [, , $days] = downloadCsv(['tipo' => 'dias', 'from' => $this->today, 'to' => $this->today, 'branch_id' => $ref->id]);

    expect($response->headers->get('Content-Disposition'))->toContain('ventas-ref-')
        ->and(array_column(array_slice($rows, 1), 3))->toBe([$this->sales->e->folio])
        ->and($days[1])->toBe([$this->today, 'Reforma', '1', '1', '0', '0', '115.00', '5.00', '110.00', '110.00', '0.00', '0.00', '0']);
});

it('escapes text that a spreadsheet would run as a formula, and only text', function () {
    expect(SalesCsvExporter::text('=SUM(A1:A9)'))->toBe("'=SUM(A1:A9)")
        ->and(SalesCsvExporter::text('+52 55'))->toBe("'+52 55")
        ->and(SalesCsvExporter::text('-queja'))->toBe("'-queja")
        ->and(SalesCsvExporter::text('@cmd'))->toBe("'@cmd")
        ->and(SalesCsvExporter::text("\tTab"))->toBe("'\tTab")
        ->and(SalesCsvExporter::text("\rCR"))->toBe("'\rCR")
        ->and(SalesCsvExporter::text('Cumpleaños'))->toBe('Cumpleaños')
        ->and(SalesCsvExporter::text(null))->toBe('');

    $this->sales->c->forceFill(['discount_reason' => '=HYPERLINK("http://x","y")'])->save();
    $this->sales->pos->staff->forceFill(['name' => '-Ana'])->save();

    [, , $rows] = downloadCsv(['tipo' => 'ventas', 'from' => $this->today, 'to' => $this->today]);
    $c = collect($rows)->firstWhere(3, $this->sales->c->folio);

    expect($c[12])->toBe("'=HYPERLINK(\"http://x\",\"y\")")
        ->and($c[4])->toBe("'-Ana")
        // Numeric cells are never escaped (amounts cannot be negative: CHECK in sales).
        ->and([$c[5], $c[9], $c[10], $c[13]])->toBe(['2', '210.00', '10.00', '200.00']);
});

it('streams a year of sales without missing any', function () {
    $template = collect(DB::table('sales')->where('id', $this->sales->a->id)->first())->except(['id', 'folio', 'folio_number', 'idempotency_key'])->all();
    $start = now()->subDays(365)->startOfDay();

    foreach (array_chunk(range(1, 1500), 500) as $chunk) {
        DB::table('sales')->insert(array_map(fn (int $i) => [
            ...$template,
            'folio' => sprintf('BIG-%06d', $i),
            'folio_number' => 100000 + $i,
            'business_date' => $start->copy()->addDays($i % 366)->toDateString(),
            'sold_at' => $start->copy()->addDays($i % 366)->setTime(12, 0),
        ], $chunk));
    }

    [, , $rows] = downloadCsv(['tipo' => 'ventas', 'from' => $start->toDateString(), 'to' => $this->today]);
    [, , $days] = downloadCsv(['tipo' => 'dias', 'from' => $start->toDateString(), 'to' => $this->today]);

    expect(count($rows))->toBe(1 + 1500 + 4)
        ->and(count($days))->toBe(1 + 366)
        ->and(array_sum(array_map(fn (array $row) => (int) $row[2], array_slice($days, 1))))->toBe(1504);
});

it('validates the type and the range', function (array $query, string $field) {
    $this->actingAs($this->admin)->get(gestion('/admin/reportes/exportar?'.http_build_query($query)))->assertSessionHasErrors($field);
})->with([
    [['tipo' => 'todo'], 'tipo'],
    [[], 'tipo'],
    [['tipo' => 'ventas', 'from' => '2025-01-01', 'to' => '2026-06-01'], 'to'],
]);

it('is admin-only', function () {
    $this->actingAs($this->sales->pos->staff)->get(gestion('/admin/reportes/exportar?tipo=ventas'))->assertForbidden();
});
