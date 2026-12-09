<?php

use App\Actions\Printing\RecordPrint;
use App\Actions\Sales\VoidSale;
use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Models\Sale;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Printing\PendingCashCopy;

/*
 * P-48: after a reload during the pause, the POS screen carries the copia de
 * caja still pending (last sale of this session and user, last 10 minutes,
 * customer ticket recorded, copy neither printed nor skipped).
 */

beforeEach(function () {
    $this->pos = posSetup();
    openCash($this->pos->staff, $this->pos->branch);
    $this->sale = fullSale($this->pos);
    app(BranchContext::class)->hydrate(null);
    $this->actingAs($this->pos->staff);
});

function recordSalePrint(Sale $sale, PrintType $type, ?User $user = null): void
{
    app(RecordPrint::class)->handle($user ?? test()->pos->staff, $sale, $type, PrintDriver::RawBt);
}

/** pendingCopy of the POS screen, as the posOrder component receives it. */
function pendingCopyOnScreen(): ?array
{
    $html = test()->get(gestion('/'))->assertOk()->getContent();

    return json_decode(Str::between($html, '<script type="application/json" id="pos-data">', '</script>'), true)['pendingCopy'];
}

it('carries the pending copy of the last sale', function () {
    recordSalePrint($this->sale, PrintType::Customer);

    expect(pendingCopyOnScreen())->toBe([
        'folio' => 'PAD-000001',
        'total' => $this->sale->total,
        'change' => $this->sale->change()?->toDecimal(),
        'copyUrl' => route('pos.sales.prints.copy', $this->sale),
        'copyPayloadUrl' => route('pos.sales.prints.copy.show', $this->sale),
    ]);
});

it('carries nothing when the copy is not pending', function (string $case) {
    match ($case) {
        'no customer ticket' => null,
        'copy printed' => [recordSalePrint($this->sale, PrintType::Customer), recordSalePrint($this->sale, PrintType::CashCopy)],
        'copy skipped' => [recordSalePrint($this->sale, PrintType::Customer), recordSalePrint($this->sale, PrintType::CashCopySkipped)],
        'only a reprint' => recordSalePrint($this->sale, PrintType::Reprint),
    };

    expect(pendingCopyOnScreen())->toBeNull();
})->with(['no customer ticket', 'copy printed', 'copy skipped', 'only a reprint']);

it('keeps the copy pending for 10 minutes', function (int $minutes, bool $pending) {
    recordSalePrint($this->sale, PrintType::Customer);
    $this->travel($minutes)->minutes();

    expect(pendingCopyOnScreen() !== null)->toBe($pending);
})->with([
    '9 minutes' => [9, true],
    '10 minutes' => [PendingCashCopy::WINDOW_MINUTES, true],
    '11 minutes' => [11, false],
]);

it('looks only at the last sale of the user', function () {
    recordSalePrint($this->sale, PrintType::Customer);
    $this->travel(1)->minutes();
    $next = fullSale($this->pos);
    recordSalePrint($next, PrintType::Customer);
    recordSalePrint($next, PrintType::CashCopy);

    expect(pendingCopyOnScreen())->toBeNull();
});

it('does not show the copy pending for another user of the same session', function () {
    recordSalePrint($this->sale, PrintType::Customer);

    $this->actingAs(User::factory()->forBranches($this->pos->branch)->create());

    expect(pendingCopyOnScreen())->toBeNull();
});

it('ignores a voided sale', function () {
    recordSalePrint($this->sale, PrintType::Customer);
    app(BranchContext::class)->hydrate($this->pos->branch);
    app(VoidSale::class)->handle($this->pos->staff, $this->sale, 'Error de captura');
    app(BranchContext::class)->hydrate(null);

    expect(pendingCopyOnScreen())->toBeNull();
});

it('shows the copy again after the reload and records it once', function () {
    recordSalePrint($this->sale, PrintType::Customer);
    $copy = pendingCopyOnScreen();

    $this->getJson($copy['copyPayloadUrl'].'?driver=rawbt')->assertOk()->assertJsonPath('driver', 'rawbt');
    $this->postJson($copy['copyUrl'], ['outcome' => 'printed', 'driver' => 'rawbt'])->assertOk();

    expect(pendingCopyOnScreen())->toBeNull();
    $this->getJson($copy['copyPayloadUrl'].'?driver=rawbt')->assertStatus(409);
});
