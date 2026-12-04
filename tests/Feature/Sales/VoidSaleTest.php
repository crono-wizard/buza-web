<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\Sales\VoidSale;
use App\Enums\AdjustmentReason;
use App\Enums\SaleStatus;
use App\Events\SaleVoided;
use App\Models\CashSessionAdjustment;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Pricing\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * ANU-01..03, CAJ-06, CAJ-11 / HU-15.
 */

beforeEach(function () {
    $this->pos = posSetup();
    $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
    $this->sale = sell($this->pos, [posLine($this->pos)]);
    sell($this->pos, [posLine($this->pos, 'sweet')], 'card');
});

function voidSale($sale, $user, string $reason = 'Cliente se arrepintió')
{
    return app(VoidSale::class)->handle($user, $sale, $reason);
}

it('voids with reason, user and date; the folio stays used (ANU-01)', function () {
    Event::fake([SaleVoided::class]);

    $voided = voidSale($this->sale, $this->pos->staff);

    expect($voided->status)->toBe(SaleStatus::Voided)
        ->and($voided->void_reason)->toBe('Cliente se arrepintió')
        ->and($voided->voided_by)->toBe($this->pos->staff->id)
        ->and($voided->voided_at)->not->toBeNull()
        ->and($voided->folio)->toBe('PAD-000001')
        ->and(sell($this->pos, [posLine($this->pos)])->folio)->toBe('PAD-000003');
    Event::assertDispatched(SaleVoided::class, fn ($event) => $event->sale->is($voided));
});

it('requires a reason', function () {
    expect(fn () => voidSale($this->sale, $this->pos->staff, '   '))->toThrow(ValidationException::class, 'motivo');
});

it('cannot void twice', function () {
    voidSale($this->sale, $this->pos->staff);

    expect(fn () => voidSale($this->sale, $this->pos->staff))->toThrow(ValidationException::class, 'ya está anulada');
});

it('does not add voided sales to the live corte (HU-15 CA1)', function () {
    voidSale($this->sale, $this->pos->staff);

    $totals = app(CashSessionSummaryBuilder::class)->build($this->session->fresh());

    expect($totals->money('net_total')->toDecimal())->toBe('105.00')
        ->and($totals->count('voided_count'))->toBe(1)
        ->and($totals->money('expected_cash')->toDecimal())->toBe('500.00');
});

it('refuses staff once the session is closed (HU-15 CA2)', function () {
    app(CloseCashSession::class)->handle($this->pos->staff, $this->session);

    expect(fn () => voidSale($this->sale, $this->pos->staff))->toThrow(AuthorizationException::class);
    expect($this->sale->fresh()->status)->toBe(SaleStatus::Completed);
});

describe('admin after the closing (ANU-02, CAJ-11)', function () {
    beforeEach(function () {
        $this->closed = app(CloseCashSession::class)->handle($this->pos->staff, $this->session, Money::of('580'));
        $this->admin = adminUser();
    });

    it('keeps the original corte and stores an adjustment', function () {
        voidSale($this->sale, $this->admin, 'Cobro duplicado');

        $session = $this->closed->fresh();
        expect($session->net_total)->toBe('185.00')
            ->and($session->sales_count)->toBe(2)
            ->and($session->cash_difference)->toBe('0.00')
            ->and($session->last_adjusted_at)->not->toBeNull();

        $adjustment = $session->currentAdjustment();
        expect($adjustment->reason)->toBe(AdjustmentReason::VoidAfterClose)
            ->and($adjustment->sale_id)->toBe($this->sale->id)
            ->and($adjustment->user_id)->toBe($this->admin->id)
            ->and($adjustment->net_total)->toBe('105.00')
            ->and($adjustment->sales_count)->toBe(1)
            ->and($adjustment->expected_cash)->toBe('500.00')
            // Against the original count: 580 − 500.
            ->and($adjustment->cash_difference)->toBe('80.00')
            ->and($adjustment->summary['voided'][0])->toMatchArray(['folio' => 'PAD-000001', 'after_close' => true]);
    });

    it('keeps every adjustment, the latest is the current one', function () {
        voidSale($this->sale, $this->admin);
        $second = $this->closed->sales()->where('folio', 'PAD-000002')->sole();
        voidSale($second, $this->admin);

        expect(CashSessionAdjustment::count())->toBe(2)
            ->and($this->closed->fresh()->currentAdjustment()->net_total)->toBe('0.00')
            ->and($this->closed->fresh()->net_total)->toBe('185.00');
    });

    it('voids a sale of another branch from the administration', function () {
        app(BranchContext::class)->hydrate(null);

        expect(voidSale($this->sale, $this->admin)->isVoided())->toBeTrue();
    });
});

it('lets the admin void in an open session without an adjustment', function () {
    voidSale($this->sale, adminUser());

    expect(CashSessionAdjustment::count())->toBe(0)
        ->and($this->session->fresh()->last_adjusted_at)->toBeNull();
});
