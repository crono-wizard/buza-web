<?php

namespace App\Actions\CashSessions;

use App\Enums\AdjustmentReason;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\Sale;
use App\Models\User;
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
    public function __construct(private CashSessionSummaryBuilder $summary) {}

    public function handle(CashSession $session, AdjustmentReason $reason, Sale $sale, User $user): CashSessionAdjustment
    {
        if ($session->isOpen() || $reason === AdjustmentReason::Reopened) {
            throw new LogicException('Solo se ajustan cajas cerradas, por una venta.');
        }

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

        return $adjustment;
    }
}
