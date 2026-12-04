<?php

namespace App\Actions\CashSessions;

use App\Enums\ActivityAction;
use App\Models\CashSession;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CAJ-05: closes the session and freezes its totals and breakdown (the
 * original corte). Counting the cash is optional. Afterwards no sales nor
 * movements go into it (they lock the session and check it is open).
 */
class CloseCashSession
{
    public function __construct(
        private CashSessionSummaryBuilder $summary,
        private ActivityLogger $activity,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, CashSession $session, ?Money $countedCash = null): CashSession
    {
        if ($countedCash?->isNegative()) {
            throw ValidationException::withMessages(['counted_cash' => 'El efectivo contado no puede ser negativo.']);
        }

        return DB::transaction(function () use ($user, $session, $countedCash) {
            $locked = CashSession::acrossBranches()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['counted_cash' => 'La caja ya está cerrada.']);
            }

            $closedAt = now()->toImmutable();
            $totals = $this->summary->build($locked, $countedCash);

            $locked->forceFill([
                ...$totals->toColumns(),
                'counted_cash' => $countedCash?->toDecimal(),
                'closed_at' => $closedAt,
                'closed_by' => $user->id,
            ])->save();

            $this->activity->log(ActivityAction::CashSessionClosed, $locked, [
                'expected_cash' => $totals->money('expected_cash')->toDecimal(),
                'counted_cash' => $countedCash?->toDecimal(),
                'cash_difference' => $totals->cashDifference?->toDecimal(),
                'net_total' => $totals->money('net_total')->toDecimal(),
            ], $user);

            return $locked;
        });
    }
}
