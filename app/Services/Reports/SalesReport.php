<?php

namespace App\Services\Reports;

use App\Enums\CashMovementType;
use App\Enums\SaleStatus;
use App\Models\CashMovement;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Pricing\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * REP-01 / REP-02: revenue per business day and the metrics of a period, for
 * one branch or all of them. Only completed sales add up; amounts are summed
 * by the database as DECIMAL and read as strings into Money.
 */
class SalesReport
{
    /**
     * @return array{days: list<array{date: CarbonImmutable, sales: int, total: Money}>, metrics: array<string, Money|int>, max: Money}
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId = null): array
    {
        $sales = fn (): Builder => Sale::acrossBranches()
            ->where('status', SaleStatus::Completed)
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn (Builder $query) => $query->where('branch_id', $branchId));

        $byDay = $sales()
            ->selectRaw('business_date, COUNT(*) AS sales, SUM(total) AS total')
            ->groupBy('business_date')
            ->get()
            ->keyBy(fn (Sale $row) => $row->business_date->toDateString());

        $days = [];
        $max = Money::zero();

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $row = $byDay->get($date->toDateString());
            $total = Money::of($row->total ?? '0');
            $max = $total->compare($max) > 0 ? $total : $max;
            $days[] = ['date' => CarbonImmutable::instance($date), 'sales' => (int) ($row->sales ?? 0), 'total' => $total];
        }

        $totals = $sales()->selectRaw(
            'COUNT(*) AS sales, COALESCE(SUM(items_count), 0) AS items, COALESCE(SUM(subtotal), 0) AS gross, COALESCE(SUM(discount_total), 0) AS discounts,
             COALESCE(SUM(total), 0) AS net, COALESCE(SUM(cash_amount), 0) AS cash, COALESCE(SUM(card_amount), 0) AS card,
             COALESCE(SUM(is_manual), 0) AS manual'
        )->toBase()->first();

        $extras = SaleItem::whereIn('sale_id', $sales()->select('id'))->sum('extras_total');

        $movements = CashMovement::query()
            ->join('cash_sessions', 'cash_sessions.id', '=', 'cash_movements.cash_session_id')
            ->whereBetween('cash_sessions.business_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId, fn ($query) => $query->where('cash_movements.branch_id', $branchId))
            ->selectRaw('cash_movements.type, SUM(cash_movements.amount) AS total')
            ->groupBy('cash_movements.type')
            ->pluck('total', 'type');

        $net = Money::of($totals->net);
        $count = (int) $totals->sales;

        return [
            'days' => $days,
            'max' => $max,
            'metrics' => [
                'sales' => $count,
                'items' => (int) $totals->items,
                'gross' => Money::of($totals->gross),
                'discounts' => Money::of($totals->discounts),
                'net' => $net,
                'average' => $count === 0 ? Money::zero() : $net->dividedBy($count),
                'extras' => Money::of((string) $extras),
                'cash' => Money::of($totals->cash),
                'card' => Money::of($totals->card),
                'withdrawals' => Money::of($movements[CashMovementType::Withdrawal->value] ?? '0'),
                'expenses' => Money::of($movements[CashMovementType::Expense->value] ?? '0'),
                'manual' => (int) $totals->manual,
            ],
        ];
    }
}
