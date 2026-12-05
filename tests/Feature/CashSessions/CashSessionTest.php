<?php

use App\Actions\CashSessions\CloseCashSession;
use App\Actions\CashSessions\RecordCashMovement;
use App\Actions\CashSessions\ReopenCashSession;
use App\Actions\Sales\VoidSale;
use App\Enums\AdjustmentReason;
use App\Enums\CashMovementType;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\User;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * CAJ-01..05, CAJ-09, CAJ-10, CAJ-03 reopening / HU-11..HU-14.
 */

beforeEach(function () {
    $this->pos = posSetup();
});

function closeCash(CashSession $session, ?User $user = null, ?string $counted = null): CashSession
{
    return app(CloseCashSession::class)->handle($user ?? $session->openedBy, $session, $counted === null ? null : Money::of($counted));
}

function movement(CashSession $session, User $user, string $amount, CashMovementType $type = CashMovementType::Withdrawal, string $reason = 'Pago de hielo')
{
    return app(RecordCashMovement::class)->handle($user, $session, $type, Money::of($amount), $reason);
}

describe('opening (CAJ-01..03, HU-11)', function () {
    it('opens with the opening float and who opened it', function () {
        $session = openCash($this->pos->staff, $this->pos->branch, '0');

        expect($session->opening_float)->toBe('0.00')
            ->and($session->opened_by)->toBe($this->pos->staff->id)
            ->and($session->branch_id)->toBe($this->pos->branch->id)
            ->and($session->scope_key)->toBe("branch:{$this->pos->branch->id}")
            ->and($session->business_date->isToday())->toBeTrue()
            ->and($session->fresh()->open_scope_key)->toBe("branch:{$this->pos->branch->id}");
    });

    it('rejects a negative float', function () {
        expect(fn () => openCash($this->pos->staff, $this->pos->branch, '-1'))->toThrow(ValidationException::class, 'negativo');
    });

    it('refuses a second open session (HU-11 CA2)', function () {
        openCash($this->pos->staff, $this->pos->branch);

        expect(fn () => openCash(adminUser(), $this->pos->branch))->toThrow(ValidationException::class, 'Ya hay una caja abierta en esta sucursal.');
    });

    it('refuses to open again the same day after closing', function () {
        closeCash(openCash($this->pos->staff, $this->pos->branch));

        expect(fn () => openCash($this->pos->staff, $this->pos->branch))->toThrow(ValidationException::class, 'solo un admin puede reabrirla');
    });

    it('asks to close a session of a previous day first', function () {
        $session = openCash($this->pos->staff, $this->pos->branch);
        $session->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        expect(fn () => openCash($this->pos->staff, $this->pos->branch))->toThrow(ValidationException::class, 'día anterior');
    });

    it('lets each branch open its own session', function () {
        $other = Branch::factory()->create();
        openCash($this->pos->staff, $this->pos->branch);

        expect(openCash(User::factory()->forBranches($other)->create(), $other)->branch_id)->toBe($other->id);
    });

    it('enforces one open session per scope in the database (CAJ-02)', function () {
        $session = openCash($this->pos->staff, $this->pos->branch);
        $row = collect($session->getAttributes())->except(['id', 'open_scope_key'])->all();

        expect(fn () => DB::table('cash_sessions')->insert([...$row, 'business_date' => now()->addDay()->toDateString()]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('enforces one session per scope and day in the database (CAJ-03)', function () {
        $session = closeCash(openCash($this->pos->staff, $this->pos->branch));
        $row = collect($session->getAttributes())->except(['id', 'open_scope_key'])->all();

        expect(fn () => DB::table('cash_sessions')->insert([...$row, 'closed_at' => null, 'closed_by' => null]))
            ->toThrow(UniqueConstraintViolationException::class);
    });
});

describe('cash movements (CAJ-10, HU-12)', function () {
    beforeEach(function () {
        $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
    });

    it('lets an admin record a withdrawal or an expense', function () {
        $admin = adminUser();
        movement($this->session, $admin, '200');
        movement($this->session, $admin, '35.50', CashMovementType::Expense, 'Servilletas');

        expect($this->session->movements()->pluck('amount')->all())->toBe(['200.00', '35.50'])
            ->and($this->session->movements()->first()->branch_id)->toBe($this->pos->branch->id);
    });

    it('lets staff with the permission record them', function () {
        $this->pos->staff->forceFill(['can_record_cash_movements' => true])->save();

        expect(movement($this->session, $this->pos->staff, '50')->user_id)->toBe($this->pos->staff->id);
    });

    it('refuses staff without the permission (HU-12 CA1)', function () {
        expect(fn () => movement($this->session, $this->pos->staff, '50'))->toThrow(AuthorizationException::class);
    });

    it('rejects amounts of 0 or less', function (string $amount) {
        expect(fn () => movement($this->session, adminUser(), $amount))->toThrow(ValidationException::class, 'mayor a 0');
    })->with(['0', '-10']);

    it('refuses movements in a closed session (HU-13 CA3)', function () {
        closeCash($this->session);

        expect(fn () => movement($this->session, adminUser(), '10'))->toThrow(ValidationException::class, 'cerrada');
    });

    it('refuses movements in a session of a previous day', function () {
        $this->session->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        expect(fn () => movement($this->session, adminUser(), '10'))->toThrow(ValidationException::class, 'día anterior');
    });
});

describe('closing (CAJ-05, HU-13)', function () {
    it('freezes totals, expected cash and the breakdown', function () {
        $pos = $this->pos;
        $session = openCash($pos->staff, $pos->branch, '500');
        $admin = adminUser();

        sell($pos, [posLine($pos), posLine($pos, 'sweet', [$pos->sweet], [[$pos->sweet, 'sweet']])], 'cash', ['discount_type' => 'percent', 'discount_value' => '10', 'discount_reason' => 'Cumpleaños']);
        sell($pos, [posLine($pos, 'healthy', [$pos->healthy])], 'card');
        sell($pos, [posLine($pos)], 'mixed', ['cash_amount' => '30', 'card_amount' => '50']);
        $voided = sell($pos, [posLine($pos)]);
        app(VoidSale::class)->handle($pos->staff, $voided, 'Error de captura');
        movement($session, $admin, '100');
        movement($session, $admin, '20', CashMovementType::Expense, 'Hielo');

        $closed = closeCash($session, $pos->staff, '600');

        // 80 + 115 = 195, 10 % = 19.50 → 20 → 175 cash; 115 card; 80 = 30 cash + 50 card.
        expect($closed->only(['sales_count', 'items_count', 'voided_count', 'manual_sales_count', 'gross_total', 'discount_total', 'net_total', 'extras_total', 'cash_total', 'card_total', 'withdrawals_total', 'expenses_total', 'expected_cash', 'counted_cash', 'cash_difference']))
            ->toBe(['sales_count' => 3, 'items_count' => 4, 'voided_count' => 1, 'manual_sales_count' => 0,
                'gross_total' => '390.00', 'discount_total' => '20.00', 'net_total' => '370.00', 'extras_total' => '10.00',
                'cash_total' => '205.00', 'card_total' => '165.00', 'withdrawals_total' => '100.00', 'expenses_total' => '20.00',
                // 500 + 205 − 100 − 20
                'expected_cash' => '585.00', 'counted_cash' => '600.00', 'cash_difference' => '15.00'])
            ->and($closed->closed_by)->toBe($pos->staff->id)
            ->and($closed->isOpen())->toBeFalse()
            ->and($closed->fresh()->open_scope_key)->toBeNull();

        $summary = $closed->fresh()->summary;
        expect(collect($summary['sizes'])->firstWhere('name', 'Grande'))->toBe(['name' => 'Grande', 'count' => 4, 'total' => '370.00'])
            ->and(collect($summary['modes'])->pluck('count', 'name')->all())->toBe(['Sin toppings' => 2, 'Endulzados' => 1, 'Sanísimos' => 1])
            ->and(collect($summary['toppings'])->firstWhere('name', 'Nuez'))->toBe(['name' => 'Nuez', 'included' => 1, 'extra' => 1, 'standalone' => 0, 'extras_total' => '10.00', 'standalone_total' => '0.00'])
            ->and($summary['standalone'])->toBe(['count' => 0, 'total' => '0.00'])
            ->and($summary['discounts'])->toBe([['type' => 'Porcentaje', 'reason' => 'Cumpleaños', 'count' => 1, 'total' => '20.00']])
            ->and($summary['movements'])->toHaveCount(2)
            ->and($summary['voided'][0])->toMatchArray(['folio' => $voided->folio, 'reason' => 'Error de captura', 'after_close' => false]);
    });

    it('closes without counting the cash', function () {
        $closed = closeCash(openCash($this->pos->staff, $this->pos->branch, '300'));

        expect($closed->counted_cash)->toBeNull()
            ->and($closed->cash_difference)->toBeNull()
            ->and($closed->expected_cash)->toBe('300.00')
            ->and($closed->sales_count)->toBe(0);
    });

    it('shows a shortage as a negative difference', function () {
        expect(closeCash(openCash($this->pos->staff, $this->pos->branch, '300'), null, '280.50')->cash_difference)->toBe('-19.50');
    });

    it('cannot close twice', function () {
        $session = closeCash(openCash($this->pos->staff, $this->pos->branch));

        expect(fn () => closeCash($session))->toThrow(ValidationException::class, 'ya está cerrada');
    });

    it('lets a session of a previous day be closed (CAJ-09)', function () {
        $session = openCash($this->pos->staff, $this->pos->branch);
        $session->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        expect(closeCash($session)->isOpen())->toBeFalse()
            ->and(openCash($this->pos->staff, $this->pos->branch)->business_date->isToday())->toBeTrue();
    });
});

describe('reopening (CAJ-03, HU-14)', function () {
    beforeEach(function () {
        $this->session = openCash($this->pos->staff, $this->pos->branch, '500');
        sell($this->pos, [posLine($this->pos)]);
        $this->closed = closeCash($this->session, null, '575');
    });

    it('keeps the replaced closing and opens the session again', function () {
        $admin = adminUser();

        $reopened = app(ReopenCashSession::class)->handle($admin, $this->closed);

        expect($reopened->isOpen())->toBeTrue()
            ->and($reopened->reopened_by)->toBe($admin->id)
            ->and($reopened->net_total)->toBeNull()
            ->and($reopened->summary)->toBeNull();

        $history = CashSessionAdjustment::sole();
        expect($history->reason)->toBe(AdjustmentReason::Reopened)
            ->and($history->sale_id)->toBeNull()
            ->and($history->superseded_closed_by)->toBe($this->pos->staff->id)
            ->and($history->net_total)->toBe('80.00')
            ->and($history->counted_cash)->toBe('575.00')
            ->and($history->cash_difference)->toBe('-5.00')
            ->and($history->summary['sizes'][0]['name'])->toBe('Grande');

        // Selling goes on and the new closing is the current corte.
        sell($this->pos, [posLine($this->pos)]);
        expect(closeCash($reopened)->net_total)->toBe('160.00');
    });

    it('is only for admins', function () {
        expect(fn () => app(ReopenCashSession::class)->handle($this->pos->staff, $this->closed))->toThrow(AuthorizationException::class);
    });

    it('only reopens today\'s session', function () {
        $this->closed->forceFill(['business_date' => now()->subDay()->toDateString(), 'opened_at' => now()->subDay()])->save();

        expect(fn () => app(ReopenCashSession::class)->handle(adminUser(), $this->closed))->toThrow(ValidationException::class, 'día de hoy');
    });

    it('refuses an open session', function () {
        $admin = adminUser();
        app(ReopenCashSession::class)->handle($admin, $this->closed);

        expect(fn () => app(ReopenCashSession::class)->handle($admin, $this->closed))->toThrow(ValidationException::class, 'ya está abierta');
    });

    it('refuses while another session of the branch is open', function () {
        // A stale session of yesterday is still open next to today's closed one.
        app(BranchContext::class)->hydrate($this->pos->branch);
        CashSession::create([
            'scope_key' => $this->closed->scope_key, 'business_date' => now()->subDay()->toDateString(),
            'opened_by' => $this->pos->staff->id, 'opened_at' => now()->subDay(), 'opening_float' => '0',
        ]);

        expect(fn () => app(ReopenCashSession::class)->handle(adminUser(), $this->closed))->toThrow(ValidationException::class, 'otra caja abierta');
    });
});
