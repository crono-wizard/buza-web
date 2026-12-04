<?php

namespace App\Services\Reports;

use App\Models\CashSession;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * REP-04: cash sessions of a period with their cash difference (of the corte
 * in force: the latest adjustment when it was adjusted), and a summary:
 * shortages, overages, closings without count and adjusted ones.
 */
class CashSessionsReport
{
    public const FILTERS = ['difference' => 'Solo con diferencia', 'adjusted' => 'Solo ajustadas'];

    /**
     * @return Builder<CashSession>
     */
    public function query(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, ?string $filter = null): Builder
    {
        $nonZero = fn (Builder $query) => $query->whereNotNull('cash_difference')->where('cash_difference', '!=', 0);

        return CashSession::acrossBranches()
            ->with('latestAdjustment')
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn (Builder $query, int $id) => $query->where('branch_id', $id))
            ->when($filter === 'adjusted', fn (Builder $query) => $query->whereNotNull('last_adjusted_at'))
            ->when($filter === 'difference', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $nonZero($query->whereNull('last_adjusted_at')))
                ->orWhere(fn (Builder $query) => $query->whereNotNull('last_adjusted_at')->whereHas('latestAdjustment', $nonZero))));
    }

    /**
     * @param  Builder<CashSession>  $query
     * @return array{sessions: int, open: int, uncounted: int, adjusted: int, with_difference: int, shortage: Money, overage: Money}
     */
    public function summary(Builder $query): array
    {
        $summary = ['sessions' => 0, 'open' => 0, 'uncounted' => 0, 'adjusted' => 0, 'with_difference' => 0, 'shortage' => Money::zero(), 'overage' => Money::zero()];

        foreach ((clone $query)->lazyById(200) as $session) {
            $summary['sessions']++;

            if ($session->isOpen()) {
                $summary['open']++;

                continue;
            }

            $summary['adjusted'] += $session->last_adjusted_at === null ? 0 : 1;
            $difference = $session->currentCashDifference();

            if ($difference === null) {
                $summary['uncounted']++;

                continue;
            }

            $difference = Money::of($difference);

            if (! $difference->isZero()) {
                $summary['with_difference']++;
                $key = $difference->isNegative() ? 'shortage' : 'overage';
                $summary[$key] = $summary[$key]->plus($difference);
            }
        }

        return $summary;
    }
}
