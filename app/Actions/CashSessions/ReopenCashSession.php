<?php

namespace App\Actions\CashSessions;

use App\Data\CashTotals;
use App\Enums\ActivityAction;
use App\Enums\AdjustmentReason;
use App\Models\CashSession;
use App\Models\CashSessionAdjustment;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CAJ-03 / HU-14: an admin reopens today's closed session of a branch if it
 * was closed by mistake. In one transaction the replaced closing is kept as an
 * immutable 'reopened' row (totals, breakdown, count, who and when closed) and
 * the session is open again; the next closing writes the new corte.
 */
class ReopenCashSession
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function handle(User $admin, CashSession $session): CashSession
    {
        if (! $admin->isAdmin()) {
            throw new AuthorizationException('Solo un admin puede reabrir una caja.');
        }

        return DB::transaction(function () use ($admin, $session) {
            $locked = CashSession::acrossBranches()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->isOpen()) {
                throw ValidationException::withMessages(['session' => 'La caja ya está abierta.']);
            }

            if (! $locked->business_date->isSameDay(now())) {
                throw ValidationException::withMessages(['session' => 'Solo se puede reabrir la caja del día de hoy.']);
            }

            $anotherOpen = CashSession::acrossBranches()->where('open_scope_key', $locked->scope_key)->exists();

            if ($anotherOpen) {
                throw ValidationException::withMessages(['session' => 'Ya hay otra caja abierta en esta sucursal.']);
            }

            $replaced = CashTotals::fromRecord($locked);
            $replacedClosing = [
                'closed_at' => $locked->closed_at?->format('Y-m-d H:i:s'),
                'net_total' => $replaced->money('net_total')->toDecimal(),
                'cash_difference' => $replaced->cashDifference?->toDecimal(),
            ];

            CashSessionAdjustment::create([
                'cash_session_id' => $locked->id,
                'reason' => AdjustmentReason::Reopened,
                'user_id' => $admin->id,
                'superseded_closed_at' => $locked->closed_at,
                'superseded_closed_by' => $locked->closed_by,
                'counted_cash' => $replaced->countedCash?->toDecimal(),
                ...$replaced->toColumns(),
                'created_at' => now(),
            ]);

            $locked->forceFill([
                ...array_fill_keys([...CashSession::COUNT_COLUMNS, ...CashSession::TOTAL_COLUMNS], null),
                'counted_cash' => null,
                'cash_difference' => null,
                'summary' => null,
                'closed_at' => null,
                'closed_by' => null,
                'last_adjusted_at' => null,
                'reopened_at' => now(),
                'reopened_by' => $admin->id,
            ])->save();

            $this->activity->log(ActivityAction::CashSessionReopened, $locked, ['replaced_closing' => $replacedClosing], $admin);

            return $locked;
        });
    }
}
