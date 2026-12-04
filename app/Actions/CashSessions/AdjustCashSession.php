<?php

namespace App\Actions\CashSessions;

use App\Data\CashTotals;
use App\Enums\ActivityAction;
use App\Enums\AdjustmentReason;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\Sale;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Pricing\Money;
use LogicException;

/**
 * CAJ-11: a closed session changed (void after close, manual sale). The
 * original corte stays untouched: the recalculated totals are inserted as an
 * adjustment and the session is marked "Ajustado". The cash difference is
 * against the original count (it is not counted again). Call inside the
 * transaction that changed the sale, with the session locked.
 */
class AdjustCashSession
{
    private const LOGGED = ['net_total', 'cash_total', 'expected_cash'];

    public function __construct(
        private CashSessionSummaryBuilder $summary,
        private ActivityLogger $activity,
    ) {}

    public function handle(CashSession $session, AdjustmentReason $reason, Sale $sale, User $user): CashSessionAdjustment
    {
        if ($session->isOpen() || $reason === AdjustmentReason::Reopened) {
            throw new LogicException('Solo se ajustan cajas cerradas, por una venta.');
        }

        $previous = $this->latestTotals($session);
        $counted = $session->counted_cash === null ? null : Money::of($session->counted_cash);
        $totals = $this->summary->build($session, $counted);

        $adjustment = CashSessionAdjustment::create([
            'cash_session_id' => $session->id,
            'reason' => $reason,
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            ...$totals->toColumns(),
            'created_at' => now(),
        ]);

        $session->forceFill(['last_adjusted_at' => $adjustment->created_at])->save();

        $this->activity->log(ActivityAction::CashSessionAdjusted, $session, [
            'reason' => $reason->value,
            'folio' => $sale->folio,
            'before' => $this->logged($previous),
            'after' => $this->logged($totals),
        ], $user);

        return $adjustment;
    }

    /** The corte in force: the latest adjustment of this closing, or the closing itself. */
    private function latestTotals(CashSession $session): CashTotals
    {
        $latest = $session->adjustments()
            ->where('reason', '!=', AdjustmentReason::Reopened)
            ->where('created_at', '>=', $session->closed_at)
            ->latest('id')
            ->first();

        return CashTotals::fromRecord($latest ?? $session);
    }

    /**
     * @return array<string, ?string>
     */
    private function logged(CashTotals $totals): array
    {
        $values = [];
        foreach (self::LOGGED as $key) {
            $values[$key] = $totals->money($key)->toDecimal();
        }
        $values['cash_difference'] = $totals->cashDifference?->toDecimal();

        return $values;
    }
}
