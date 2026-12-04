<?php

namespace App\Data;

use App\Enums\AdjustmentReason;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\Sale;
use App\Services\CashSessions\CashSessionSummaryBuilder;
use App\Services\Pricing\Money;
use Illuminate\Support\Collection;

/**
 * What a corte shows (CAJ-04, CAJ-05, CAJ-11): live totals of an open session,
 * or the original closing plus the current adjustment ("Ajustado") and the
 * closings replaced by a reopening.
 */
final readonly class CashReport
{
    /**
     * @param  Collection<int, Sale>  $sales
     * @param  Collection<int, CashSessionAdjustment>  $replaced
     */
    private function __construct(
        public CashSession $session,
        public CashTotals $totals,
        public ?CashTotals $adjusted,
        public ?CashSessionAdjustment $adjustment,
        public Collection $replaced,
        public Collection $sales,
    ) {}

    public static function for(CashSession $session): self
    {
        $session->loadMissing(['openedBy', 'closedBy', 'branch']);
        $adjustment = $session->isOpen() ? null : $session->currentAdjustment()?->load(['user', 'sale']);

        return new self(
            session: $session,
            totals: $session->isOpen() ? app(CashSessionSummaryBuilder::class)->build($session) : CashTotals::fromRecord($session),
            adjusted: $adjustment ? CashTotals::fromRecord($adjustment) : null,
            adjustment: $adjustment,
            replaced: $session->adjustments()->where('reason', AdjustmentReason::Reopened)->with(['user', 'supersededClosedBy'])->orderBy('id')->get(),
            sales: $session->sales()->with('user')->orderBy('id')->get(),
        );
    }

    public function isLive(): bool
    {
        return $this->session->isOpen();
    }

    /** The totals in force: the adjustment if there is one. */
    public function current(): CashTotals
    {
        return $this->adjusted ?? $this->totals;
    }

    /** Adjusted minus original, for one money key. */
    public function difference(string $key): Money
    {
        return $this->current()->money($key)->minus($this->totals->money($key));
    }
}
