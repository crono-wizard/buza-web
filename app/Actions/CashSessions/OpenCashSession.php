<?php

namespace App\Actions\CashSessions;

use App\Enums\ActivityAction;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\CashSessions\CashSessionScope;
use App\Services\CashSessions\CurrentCashSession;
use App\Services\Pricing\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * CAJ-01..03: opens the session of the active branch with its opening float
 * (required, may be 0). One open session per scope and one per day: checked
 * here for the message and enforced by the UNIQUE keys.
 */
class OpenCashSession
{
    public function __construct(
        private CashSessionScope $scope,
        private CurrentCashSession $current,
        private ActivityLogger $activity,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Branch $branch, Money $openingFloat): CashSession
    {
        if ($openingFloat->isNegative()) {
            throw ValidationException::withMessages(['opening_float' => 'El fondo no puede ser negativo.']);
        }

        $open = $this->current->find($branch, $user);

        if ($open !== null) {
            throw ValidationException::withMessages(['opening_float' => $open->isStale()
                ? 'Hay una caja abierta de un día anterior: ciérrala antes de abrir otra.'
                : 'Ya hay una caja abierta en esta sucursal.']);
        }

        if ($this->current->today($branch, $user) !== null) {
            throw ValidationException::withMessages(['opening_float' => 'La caja de hoy ya se cerró; solo un admin puede reabrirla.']);
        }

        $now = now()->toImmutable();

        try {
            $session = CashSession::create([
                'branch_id' => $branch->id,
                'scope_key' => $this->scope->key($branch, $user),
                'business_date' => $this->scope->businessDate($now)->toDateString(),
                'opened_by' => $user->id,
                'opened_at' => $now,
                'opening_float' => $openingFloat->toDecimal(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone opened it at the same moment.
            throw ValidationException::withMessages(['opening_float' => 'Ya hay una caja abierta en esta sucursal.']);
        }

        $this->activity->log(ActivityAction::CashSessionOpened, $session, ['opening_float' => $openingFloat->toDecimal()], $user);

        return $session;
    }
}
