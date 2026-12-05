<?php

namespace App\Services\Reports;

use App\Enums\AdjustmentReason;
use App\Enums\DiscountType;
use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * REP-05: discounts of completed sales by user and by reason, and the voided
 * sales of the period (the only report that looks at them) by who voided them,
 * with how many were voided after their cash session was closed (those that
 * produced an adjustment, CAJ-11). Period by the sale's business day.
 */
class DiscountReport
{
    /**
     * @return array{discounts: array{count: int, total: Money, gross: Money}, byUser: list<array>, byReason: list<array>, voids: array{count: int, total: Money, after_close: int}, voidsByUser: list<array>}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null, bool $includeLegacy = true): array
    {
        $discounted = fn (): Builder => CompletedSales::query($from, $to, $branchId, $includeLegacy)
            ->where('sales.discount_type', '!=', DiscountType::None);

        $totals = $discounted()->selectRaw('COUNT(*) AS count, COALESCE(SUM(discount_total), 0) AS total, COALESCE(SUM(subtotal), 0) AS gross')->toBase()->first();

        $byUser = $discounted()
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->selectRaw('users.name AS name, COUNT(*) AS count, SUM(sales.discount_total) AS total')
            ->groupBy('sales.user_id', 'users.name')
            ->orderByDesc('total')->orderBy('name')
            ->toBase()->get()
            ->map(fn ($row) => ['name' => $row->name, 'count' => (int) $row->count, 'total' => Money::of($row->total)])
            ->all();

        $byReason = $discounted()
            ->selectRaw('sales.discount_type AS type, sales.discount_reason AS reason, COUNT(*) AS count, SUM(sales.discount_total) AS total')
            ->groupBy('sales.discount_type', 'sales.discount_reason')
            ->orderByDesc('total')->orderBy('reason')
            ->toBase()->get()
            ->map(fn ($row) => [
                'type' => DiscountType::from($row->type)->label(),
                'reason' => (string) $row->reason,
                'count' => (int) $row->count,
                'total' => Money::of($row->total),
            ])->all();

        $voidsByUser = Sale::acrossBranches()
            ->where('sales.status', SaleStatus::Voided)
            ->whereBetween('sales.business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn (Builder $query) => $query->where('sales.branch_id', $branchId))
            ->leftJoin('users', 'users.id', '=', 'sales.voided_by')
            ->selectRaw(
                'users.name AS name, COUNT(*) AS count, SUM(sales.total) AS total,
                 SUM(EXISTS (SELECT 1 FROM cash_session_adjustments a WHERE a.sale_id = sales.id AND a.reason = ?)) AS after_close',
                [AdjustmentReason::VoidAfterClose->value],
            )
            ->groupBy('sales.voided_by', 'users.name')
            ->orderByDesc('count')->orderBy('name')
            ->toBase()->get()
            ->map(fn ($row) => [
                'name' => (string) $row->name,
                'count' => (int) $row->count,
                'total' => Money::of($row->total),
                'after_close' => (int) $row->after_close,
            ])->all();

        return [
            'discounts' => ['count' => (int) $totals->count, 'total' => Money::of($totals->total), 'gross' => Money::of($totals->gross)],
            'byUser' => $byUser,
            'byReason' => $byReason,
            'voids' => [
                'count' => array_sum(array_column($voidsByUser, 'count')),
                'total' => array_reduce($voidsByUser, fn (Money $sum, array $row) => $sum->plus($row['total']), Money::zero()),
                'after_close' => array_sum(array_column($voidsByUser, 'after_close')),
            ],
            'voidsByUser' => $voidsByUser,
        ];
    }
}
