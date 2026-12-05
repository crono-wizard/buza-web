<?php

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * REP-01: the admin revenue panel opens on today (America/Mexico_City), all
 * branches and legacy sales included; a chosen range is kept, and "Hoy" /
 * "Este mes" are plain links with the right range.
 */

beforeEach(function () {
    // 21:30 in Mexico City is already the next day in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-12-05 21:30', 'America/Mexico_City'));
    $this->pad = Branch::factory()->create(['code' => 'PAD', 'name' => 'Pádel']);
    $this->ref = Branch::factory()->create(['code' => 'REF', 'name' => 'Reforma']);
    $this->actingAs(adminUser());
});

/** A completed cash sale of this business day. */
function panelSale(Branch $branch, string $date, string $total): void
{
    static $folio = 0;
    $folio++;
    $user = User::factory()->forBranches($branch)->create();
    $session = DB::table('cash_sessions')->insertGetId(['branch_id' => $branch->id, 'scope_key' => "branch:{$branch->id}:{$folio}", 'business_date' => $date, 'opened_by' => $user->id, 'opened_at' => "{$date} 10:00:00", 'opening_float' => '0.00', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sales')->insert(['branch_id' => $branch->id, 'cash_session_id' => $session, 'user_id' => $user->id, 'folio_number' => $folio, 'folio' => sprintf('%s-%06d', $branch->code, $folio), 'business_date' => $date, 'sold_at' => "{$date} 12:00:00", 'items_count' => 1, 'subtotal' => $total, 'total' => $total, 'payment_method' => 'cash', 'cash_amount' => $total, 'card_amount' => '0.00', 'created_at' => now(), 'updated_at' => now()]);
}

it('opens on today, all branches and legacy included', function () {
    panelSale($this->pad, '2026-12-04', '80.00');
    panelSale($this->pad, '2026-12-05', '105.00');
    panelSale($this->ref, '2026-12-05', '85.00');

    $response = $this->get(gestion('/'))->assertOk()
        ->assertViewHas('from', fn (CarbonImmutable $from) => $from->toDateString() === '2026-12-05')
        ->assertViewHas('to', fn (CarbonImmutable $to) => $to->toDateString() === '2026-12-05')
        ->assertViewHas('branchId', null)
        ->assertViewHas('includeLegacy', true)
        ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 2 && $metrics['net']->toDecimal() === '190.00')
        ->assertSee('value="2026-12-05"', false)
        ->assertSee('name="include_legacy" value="1" checked', false);

    expectNoInlineCode($response->getContent());
});

it('keeps a chosen range', function () {
    panelSale($this->pad, '2026-11-20', '80.00');
    panelSale($this->pad, '2026-12-01', '105.00');
    panelSale($this->pad, '2026-12-05', '85.00');

    $this->get(gestion('/?from=2026-11-01&to=2026-12-01&branch_id='.$this->pad->id))
        ->assertViewHas('from', fn (CarbonImmutable $from) => $from->toDateString() === '2026-11-01')
        ->assertViewHas('to', fn (CarbonImmutable $to) => $to->toDateString() === '2026-12-01')
        ->assertViewHas('branchId', $this->pad->id)
        ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 2 && $metrics['net']->toDecimal() === '185.00');

    // Only "to": from is today, as the default.
    $this->get(gestion('/?to=2026-12-05'))->assertViewHas('from', fn (CarbonImmutable $from) => $from->toDateString() === '2026-12-05');
});

it('links "Hoy" and "Este mes" with the right range, marking the current one', function () {
    $hoy = route('gestion.home', ['from' => '2026-12-05', 'to' => '2026-12-05']);
    $mes = route('gestion.home', ['from' => '2026-12-01', 'to' => '2026-12-05']);

    $html = $this->get(gestion('/'))
        ->assertViewHas('shortcuts', [
            ['label' => 'Hoy', 'url' => $hoy, 'active' => true],
            ['label' => 'Este mes', 'url' => $mes, 'active' => false],
        ])
        ->getContent();

    expect($html)->toMatch('/<a href="'.preg_quote(e($hoy), '/').'"\\s+aria-current="true"[^>]*>Hoy<\/a>/')
        ->and($html)->toMatch('/<a href="'.preg_quote(e($mes), '/').'"\\s+class="[^"]*"\\s*>Este mes<\/a>/');

    panelSale($this->pad, '2026-12-01', '105.00');
    panelSale($this->pad, '2026-12-05', '85.00');

    $this->get($mes)
        ->assertViewHas('shortcuts', fn (array $shortcuts) => ! $shortcuts[0]['active'] && $shortcuts[1]['active'])
        ->assertViewHas('metrics', fn (array $metrics) => $metrics['sales'] === 2);
});

it('keeps the branch and the legacy filter in the shortcuts', function () {
    $this->get(gestion("/?from=2026-11-01&to=2026-11-30&branch_id={$this->ref->id}&include_legacy=0"))
        ->assertViewHas('shortcuts', fn (array $shortcuts) => $shortcuts[0]['url'] === route('gestion.home', ['from' => '2026-12-05', 'to' => '2026-12-05', 'branch_id' => $this->ref->id, 'include_legacy' => 0])
            && $shortcuts[1]['url'] === route('gestion.home', ['from' => '2026-12-01', 'to' => '2026-12-05', 'branch_id' => $this->ref->id, 'include_legacy' => 0])
            && ! $shortcuts[0]['active'] && ! $shortcuts[1]['active']);
});
