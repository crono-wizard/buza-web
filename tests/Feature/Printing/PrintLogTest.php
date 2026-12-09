<?php

use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Models\Branch;
use App\Models\PrintLog;
use App\Models\Sale;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * TIC-02..05, TIC-07: print requests from a device and their print_logs (TIC-04).
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch);
    $this->sale = fullSale($this->pos);
    app(BranchContext::class)->hydrate(null);
    $this->actingAs($this->pos->staff);
});

function printSale(int $saleId, string $job, string $driver = 'browser', array $extra = [])
{
    return test()->postJson(gestion("/ventas/{$saleId}/impresiones"), ['job' => $job, 'driver' => $driver, ...$extra]);
}

function recordCopy(int $saleId, string $outcome, string $driver = 'rawbt')
{
    return test()->postJson(gestion("/ventas/{$saleId}/impresiones/copia"), ['outcome' => $outcome, 'driver' => $driver]);
}

describe('after charging (TIC-02, HU-08, HU-09)', function () {
    it('answers the POS with the print URL', function () {
        $response = $this->postJson(gestion('/ventas'), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [posLine($this->pos)],
            'discount_type' => 'none',
            'payment_method' => 'cash',
        ])->assertCreated();

        $sale = Sale::where('folio', $response->json('folio'))->sole();
        expect($response->json('printUrl'))->toBe(route('pos.sales.prints.store', $sale))
            ->and($response->json('copyUrl'))->toBe(route('pos.sales.prints.copy', $sale))
            ->and($response->json('ticketUrl'))->toBe(route('pos.sales.ticket', $sale))
            ->and(PrintLog::count())->toBe(0);   // recorded when the device asks to print
    });

    it('records the customer ticket and the copia de caja with user and driver', function () {
        printSale($this->sale->id, 'original')->assertOk()->assertJson([
            'driver' => 'browser',
            'urls' => [
                route('pos.sales.ticket', [$this->sale, 'tipo' => 'cliente']),
                route('pos.sales.ticket', [$this->sale, 'tipo' => 'caja']),
            ],
        ]);

        $logs = PrintLog::orderBy('id')->get();
        expect($logs->map(fn (PrintLog $log) => [$log->type, $log->driver, $log->sale_id, $log->cash_session_id, $log->user_id])->all())->toBe([
            [PrintType::Customer, PrintDriver::Browser, $this->sale->id, null, $this->pos->staff->id],
            [PrintType::CashCopy, PrintDriver::Browser, $this->sale->id, null, $this->pos->staff->id],
        ])
            ->and($logs[0]->created_at)->not->toBeNull()
            ->and($this->sale->printLogs()->count())->toBe(2);
    });

    it('sends both documents to RawBT in one ESC/POS payload: customer, cut, copy', function () {
        $response = printSale($this->sale->id, 'original', 'rawbt')->assertOk()->assertJsonPath('driver', 'rawbt')->assertJsonMissingPath('urls');

        $bytes = base64_decode($response->json('escpos'), true);
        expect($bytes)->toBeString()
            ->and(substr_count($bytes, "\x1dV"))->toBe(2)
            ->and(substr_count($bytes, "\x1dv0"))->toBe(1)          // logo only on the customer ticket
            ->and(strpos($bytes, 'Folio: PAD-000001'))->toBeLessThan(strpos($bytes, 'CAJA  PAD-000001'))
            ->and($bytes)->toContain("Atendi\xA2: Cajera Ana")->not->toContain('Atendió')
            ->and(PrintLog::pluck('driver')->all())->toBe([PrintDriver::RawBt, PrintDriver::RawBt]);
    });
});

describe('pause between ticket and copia de caja (P-48)', function () {
    it('sends and records only the customer ticket, with the copy for later in the browser', function () {
        printSale($this->sale->id, 'customer')->assertOk()->assertExactJson([
            'driver' => 'browser',
            'urls' => [route('pos.sales.ticket', [$this->sale, 'tipo' => 'cliente'])],
            'copy' => ['driver' => 'browser', 'urls' => [route('pos.sales.ticket', [$this->sale, 'tipo' => 'caja'])]],
        ]);

        expect(PrintLog::sole()->only(['type', 'driver', 'sale_id']))
            ->toBe(['type' => PrintType::Customer, 'driver' => PrintDriver::Browser, 'sale_id' => $this->sale->id]);
    });

    it('sends the customer ticket and the copy to RawBT as two payloads with their feed', function () {
        $response = printSale($this->sale->id, 'customer', 'rawbt', ['feed' => 6])->assertOk()->assertJsonPath('copy.driver', 'rawbt');

        $customer = base64_decode($response->json('escpos'), true);
        $copy = base64_decode($response->json('copy.escpos'), true);
        expect($customer)->toContain('Folio: PAD-000001')->not->toContain('CAJA  PAD-000001')
            ->and(substr_count($customer, "\x1bd\x06\x1dV"))->toBe(1)
            ->and($copy)->toContain('CAJA  PAD-000001')->not->toContain('Folio: PAD-000001')
            ->and(substr_count($copy, "\x1bd\x06\x1dV"))->toBe(1)
            ->and(PrintLog::pluck('type')->all())->toBe([PrintType::Customer]);
    });

    it('records the copy when the POS prints it', function () {
        printSale($this->sale->id, 'customer', 'rawbt');

        recordCopy($this->sale->id, 'printed')->assertOk()->assertExactJson(['recorded' => 'cash_copy']);

        expect(PrintLog::orderBy('id')->get()->map(fn (PrintLog $log) => [$log->type, $log->driver, $log->sale_id, $log->user_id])->all())->toBe([
            [PrintType::Customer, PrintDriver::RawBt, $this->sale->id, $this->pos->staff->id],
            [PrintType::CashCopy, PrintDriver::RawBt, $this->sale->id, $this->pos->staff->id],
        ]);
    });

    it('records a skipped copy', function () {
        recordCopy($this->sale->id, 'skipped', 'browser')->assertOk()->assertExactJson(['recorded' => 'cash_copy_skipped']);

        expect(PrintLog::sole()->only(['type', 'driver', 'sale_id', 'user_id']))->toBe([
            'type' => PrintType::CashCopySkipped, 'driver' => PrintDriver::Browser, 'sale_id' => $this->sale->id, 'user_id' => $this->pos->staff->id,
        ])->and(PrintType::CashCopySkipped->label())->toBe('Copia de caja omitida');
    });

    it('rejects an unknown outcome or driver without recording', function (array $data, string $field) {
        $this->postJson(gestion("/ventas/{$this->sale->id}/impresiones/copia"), $data)->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(PrintLog::count())->toBe(0);
    })->with([
        'outcome' => [['outcome' => 'lost', 'driver' => 'rawbt'], 'outcome'],
        'no outcome' => [['driver' => 'rawbt'], 'outcome'],
        'driver' => [['outcome' => 'printed', 'driver' => 'fax'], 'driver'],
    ]);

    it('hides the copy of a sale of another branch (RNF-13)', function () {
        $other = Branch::factory()->create(['code' => 'REF']);
        $this->actingAs(User::factory()->forBranches($other)->create());

        recordCopy($this->sale->id, 'skipped')->assertNotFound();
        expect(PrintLog::count())->toBe(0);
    });

    it('keeps sending both parts together for the original', function () {
        $bytes = base64_decode(printSale($this->sale->id, 'original', 'rawbt', ['feed' => 2])->assertJsonMissingPath('copy')->json('escpos'), true);

        expect(substr_count($bytes, "\x1bd\x02\x1dV"))->toBe(2);
    });

    it('feeds 4 lines when the device sends no feed', function () {
        $bytes = base64_decode(printSale($this->sale->id, 'reprint', 'rawbt')->json('escpos'), true);

        expect($bytes)->toEndWith("\x1bd\x04\x1dVA\x03");
    });

    it('rejects a feed outside 0..10', function (mixed $feed) {
        printSale($this->sale->id, 'original', 'rawbt', ['feed' => $feed])->assertUnprocessable()->assertJsonValidationErrors('feed');

        expect(PrintLog::count())->toBe(0);
    })->with([-1, 11, 'x', 2.5]);
});

describe('copia de caja once per sale and again after a reload (P-48)', function () {
    function copyPayload(int $saleId, array $query = ['driver' => 'rawbt'])
    {
        return test()->getJson(gestion("/ventas/{$saleId}/impresiones/copia?".http_build_query($query)));
    }

    it('sends the pending copy again with the device driver and feed, without recording it', function () {
        printSale($this->sale->id, 'customer', 'rawbt');

        $bytes = base64_decode(copyPayload($this->sale->id, ['driver' => 'rawbt', 'feed' => 6])->assertOk()->assertJsonPath('driver', 'rawbt')->json('escpos'), true);
        copyPayload($this->sale->id, ['driver' => 'browser'])->assertOk()->assertExactJson([
            'driver' => 'browser', 'urls' => [route('pos.sales.ticket', [$this->sale, 'tipo' => 'caja'])],
        ]);

        expect($bytes)->toContain('CAJA  PAD-000001')->not->toContain('Folio: PAD-000001')
            ->and(substr_count($bytes, "\x1bd\x06\x1dV"))->toBe(1)
            ->and(PrintLog::pluck('type')->all())->toBe([PrintType::Customer]);
    });

    it('answers 409 for the copy once it is recorded', function (string $how) {
        ($how === 'original' ? printSale($this->sale->id, 'original', 'rawbt') : recordCopy($this->sale->id, $how))->assertOk();
        $logs = PrintLog::count();

        copyPayload($this->sale->id)->assertStatus(409)->assertJson(['message' => 'La copia de caja de esta venta ya quedó registrada.']);
        expect(PrintLog::count())->toBe($logs);
    })->with(['printed', 'skipped', 'printed with the original' => 'original']);

    it('records the copy only once when two tabs send it (409)', function (string $first, string $second) {
        printSale($this->sale->id, 'customer', 'rawbt');

        recordCopy($this->sale->id, $first)->assertOk();
        recordCopy($this->sale->id, $second)->assertStatus(409)->assertJson(['message' => 'La copia de caja de esta venta ya quedó registrada.']);

        expect(PrintLog::orderBy('id')->pluck('type')->all())
            ->toBe([PrintType::Customer, $first === 'printed' ? PrintType::CashCopy : PrintType::CashCopySkipped]);
    })->with([
        'printed twice' => ['printed', 'printed'],
        'printed, then skipped' => ['printed', 'skipped'],
        'skipped, then printed' => ['skipped', 'printed'],
    ]);

    it('answers 409 to the copy of a sale printed with the original', function () {
        printSale($this->sale->id, 'original', 'rawbt');

        recordCopy($this->sale->id, 'skipped')->assertStatus(409);
        expect(PrintLog::pluck('type')->all())->toBe([PrintType::Customer, PrintType::CashCopy]);
    });

    it('still records the copy after a reprint', function () {
        printSale($this->sale->id, 'customer', 'rawbt');
        printSale($this->sale->id, 'reprint', 'rawbt');

        recordCopy($this->sale->id, 'printed')->assertOk();
    });

    it('rejects an unknown driver or feed without answering the copy', function (array $query, string $field) {
        copyPayload($this->sale->id, $query)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'no driver' => [[], 'driver'],
        'driver' => [['driver' => 'fax'], 'driver'],
        'feed' => [['driver' => 'rawbt', 'feed' => 11], 'feed'],
    ]);

    it('hides the copy of a sale of another branch (RNF-13)', function () {
        $other = Branch::factory()->create(['code' => 'REF']);
        $this->actingAs(User::factory()->forBranches($other)->create());

        copyPayload($this->sale->id)->assertNotFound();
    });

    it('requires login', function () {
        auth()->logout();

        copyPayload($this->sale->id)->assertUnauthorized();
    });
});

describe('reprint (TIC-03, HU-10)', function () {
    it('records a reprint with the user who asked', function () {
        printSale($this->sale->id, 'reprint')->assertOk()
            ->assertJson(['urls' => [route('pos.sales.ticket', [$this->sale, 'tipo' => 'reimpresion'])]]);

        expect(PrintLog::sole()->only(['type', 'user_id']))->toBe(['type' => PrintType::Reprint, 'user_id' => $this->pos->staff->id]);
    });

    it('prints REIMPRESIÓN in ESC/POS too', function () {
        $bytes = base64_decode(printSale($this->sale->id, 'reprint', 'rawbt')->json('escpos'));

        expect($bytes)->toContain("REIMPRESI\xE0N")->and(substr_count($bytes, "\x1dV"))->toBe(1);
    });
});

describe('corte (TIC-05)', function () {
    it('records the corte print', function () {
        $this->postJson(gestion("/caja/{$this->session->id}/impresiones"), ['job' => 'cash_report', 'driver' => 'browser'])
            ->assertOk()->assertJson(['urls' => [route('pos.cash.print', $this->session)]]);

        expect(PrintLog::sole()->only(['type', 'cash_session_id', 'sale_id']))
            ->toBe(['type' => PrintType::CashReport, 'cash_session_id' => $this->session->id, 'sale_id' => null]);
    });

    it('sends the corte to RawBT', function () {
        $bytes = base64_decode($this->postJson(gestion("/caja/{$this->session->id}/impresiones"), ['job' => 'cash_report', 'driver' => 'rawbt'])->json('escpos'));

        expect($bytes)->toContain('CORTE DE CAJA')->toContain('EN CURSO');
    });
});

describe('validation and access', function () {
    it('rejects unknown jobs and drivers without recording', function (string $path, array $data, string $field) {
        $path = str_replace(['{sale}', '{session}'], [$this->sale->id, $this->session->id], $path);

        $this->postJson(gestion($path), $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        expect(PrintLog::count())->toBe(0);
    })->with([
        'driver qztray' => ['/ventas/{sale}/impresiones', ['job' => 'original', 'driver' => 'qztray'], 'driver'],
        'no driver' => ['/ventas/{sale}/impresiones', ['job' => 'original'], 'driver'],
        'corte job for a sale' => ['/ventas/{sale}/impresiones', ['job' => 'cash_report', 'driver' => 'browser'], 'job'],
        'sale job for a corte' => ['/caja/{session}/impresiones', ['job' => 'original', 'driver' => 'browser'], 'job'],
        'no job' => ['/caja/{session}/impresiones', ['driver' => 'rawbt'], 'job'],
    ]);

    it('hides sales and cortes of another branch (RNF-13)', function (string $path) {
        $other = Branch::factory()->create(['code' => 'REF']);
        $otherStaff = User::factory()->forBranches($other)->create();
        $path = str_replace(['{sale}', '{session}'], [$this->sale->id, $this->session->id], $path);

        $this->actingAs($otherStaff)->postJson(gestion($path), ['job' => str_contains($path, 'caja') ? 'cash_report' : 'reprint', 'driver' => 'browser'])->assertNotFound();
        expect(PrintLog::count())->toBe(0);
    })->with(['/ventas/{sale}/impresiones', '/caja/{session}/impresiones']);

    it('requires login', function () {
        auth()->logout();

        $this->post(gestion("/ventas/{$this->sale->id}/impresiones"), ['job' => 'reprint', 'driver' => 'browser'])->assertRedirect(route('login'));
    });

    it('lets the admin print sales and cortes of any branch', function () {
        $admin = adminUser();

        $this->actingAs($admin)->postJson(gestion("/admin/ventas/{$this->sale->id}/impresiones"), ['job' => 'reprint', 'driver' => 'browser'])
            ->assertOk()->assertJson(['urls' => [route('admin.sales.ticket', [$this->sale, 'tipo' => 'reimpresion'])]]);
        $this->postJson(gestion("/admin/cajas/{$this->session->id}/impresiones"), ['job' => 'cash_report', 'driver' => 'rawbt'])->assertOk();
        $this->get(gestion("/admin/ventas/{$this->sale->id}/ticket?tipo=reimpresion"))->assertOk()->assertSee('REIMPRESIÓN');

        expect(PrintLog::orderBy('id')->get()->map(fn (PrintLog $log) => [$log->type, $log->user_id])->all())
            ->toBe([[PrintType::Reprint, $admin->id], [PrintType::CashReport, $admin->id]]);
    });

    it('keeps staff out of the admin print routes', function () {
        $this->postJson(gestion("/admin/ventas/{$this->sale->id}/impresiones"), ['job' => 'reprint', 'driver' => 'browser'])->assertForbidden();
    });
});

it('stores exactly one subject per print (CHECK)', function (?bool $sale, ?bool $session) {
    expect(fn () => DB::table('print_logs')->insert([
        'type' => 'reprint', 'driver' => 'browser', 'user_id' => $this->pos->staff->id, 'created_at' => now(),
        'sale_id' => $sale ? $this->sale->id : null, 'cash_session_id' => $session ? $this->session->id : null,
    ]))->toThrow(QueryException::class);
})->with(['none' => [false, false], 'both' => [true, true]]);

it('accepts only known types and drivers (CHECK)', function (array $values) {
    expect(fn () => DB::table('print_logs')->insert([
        'type' => 'reprint', 'driver' => 'browser', 'user_id' => $this->pos->staff->id, 'created_at' => now(), 'sale_id' => $this->sale->id, ...$values,
    ]))->toThrow(QueryException::class);
})->with([[['type' => 'email']], [['driver' => 'fax']]]);

it('accepts every print type of the enum (CHECK)', function (PrintType $type) {
    DB::table('print_logs')->insert([
        'type' => $type->value, 'driver' => 'rawbt', 'user_id' => $this->pos->staff->id, 'created_at' => now(), 'sale_id' => $this->sale->id,
    ]);

    expect(PrintLog::sole()->type)->toBe($type);
})->with(PrintType::cases());
