<?php

namespace App\Actions\CashSessions;

use App\Enums\ActivityAction;
use App\Enums\CashMovementType;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Pricing\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CAJ-10: withdrawal or expense of an open session. Admins always; staff only
 * with can_record_cash_movements (USR-06). The session is locked so it cannot
 * be closed in between.
 */
class RecordCashMovement
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function handle(User $user, CashSession $session, CashMovementType $type, Money $amount, string $reason): CashMovement
    {
        if (! $user->isAdmin() && ! $user->can_record_cash_movements) {
            throw new AuthorizationException('No tienes permiso para registrar movimientos de efectivo.');
        }

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages(['amount' => 'El monto debe ser mayor a 0.']);
        }

        return DB::transaction(function () use ($user, $session, $type, $amount, $reason) {
            $locked = CashSession::acrossBranches()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['amount' => 'La caja ya está cerrada.']);
            }

            if ($locked->isStale()) {
                throw ValidationException::withMessages(['amount' => 'La caja es de un día anterior: ciérrala antes de seguir.']);
            }

            $movement = CashMovement::create([
                'cash_session_id' => $locked->id,
                'branch_id' => $locked->branch_id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $amount->toDecimal(),
                'reason' => trim($reason),
                'moved_at' => now(),
            ]);

            $this->activity->log(ActivityAction::CashMovementCreated, $movement, [
                'type' => $type->value,
                'amount' => $amount->toDecimal(),
                'reason' => $movement->reason,
                'cash_session_id' => $locked->id,
            ], $user);

            return $movement;
        });
    }
}
