<?php

namespace App\Actions\Sales;

use App\Actions\CashSessions\AdjustCashSession;
use App\Enums\ActivityAction;
use App\Enums\AdjustmentReason;
use App\Enums\SaleStatus;
use App\Events\SaleVoided;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Pricing\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ANU-01..03: a sale is never deleted; it is voided with a reason. Staff only
 * while its session is open (in their active branch, enforced by the scoped
 * binding); admins always. After the closing the original corte stays and an
 * adjustment is stored (CAJ-06, CAJ-11).
 */
class VoidSale
{
    public function __construct(
        private AdjustCashSession $adjust,
        private ActivityLogger $activity,
    ) {}

    /**
     * @throws AuthorizationException|ValidationException
     */
    public function handle(User $user, Sale $sale, string $reason): Sale
    {
        $reason = trim($reason);

        // P-45: a legacy sale is history: it has no cash session and is never voided.
        if ($sale->isLegacy()) {
            throw ValidationException::withMessages(['void_reason' => 'Una venta del sistema anterior no se puede anular.']);
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['void_reason' => 'Escribe el motivo de la anulación.']);
        }

        $sale = DB::transaction(function () use ($user, $sale, $reason) {
            $session = CashSession::acrossBranches()->whereKey($sale->cash_session_id)->lockForUpdate()->firstOrFail();
            $locked = Sale::acrossBranches()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                throw ValidationException::withMessages(['void_reason' => 'La venta ya está anulada.']);
            }

            if (! $session->isOpen() && ! $user->isAdmin()) {
                throw new AuthorizationException('La caja de esta venta ya se cerró: solo un admin puede anularla.');
            }

            $locked->forceFill([
                'status' => SaleStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => $reason,
            ])->save();

            $this->activity->log(ActivityAction::SaleVoided, $locked, [
                'folio' => $locked->folio,
                'total' => Money::of($locked->total)->toDecimal(),
                'reason' => $reason,
                'after_close' => ! $session->isOpen(),
            ], $user);

            if (! $session->isOpen()) {
                $this->adjust->handle($session, AdjustmentReason::VoidAfterClose, $locked, $user);
            }

            return $locked;
        });

        SaleVoided::dispatch($sale);

        return $sale;
    }
}
