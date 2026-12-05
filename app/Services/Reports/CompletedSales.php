<?php

namespace App\Services\Reports;

use App\Enums\SaleStatus;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The sales every report adds up: completed (never voided), by business day,
 * of one branch or all of them; legacy ones only if asked (REP-06, P-45; the
 * filter is on by default).
 */
class CompletedSales
{
    /**
     * @return Builder<Sale>
     */
    public static function query(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, bool $includeLegacy = true): Builder
    {
        return Sale::acrossBranches()
            ->where('sales.status', SaleStatus::Completed)
            ->whereBetween('sales.business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn (Builder $query) => $query->where('sales.branch_id', $branchId))
            ->unless($includeLegacy, fn (Builder $query) => $query->notLegacy());
    }
}
