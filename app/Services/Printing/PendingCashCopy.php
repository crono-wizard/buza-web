<?php

namespace App\Services\Printing;

use App\Enums\PrintType;
use App\Models\CashSession;
use App\Models\Sale;
use App\Models\User;

/**
 * P-48: the copia de caja the POS was waiting for when the tab reloaded
 * (Chrome may discard it while RawBT is in front). Only the last sale of the
 * open session by this user, sold within the last minutes, with its customer
 * ticket recorded and the copy neither printed nor skipped. The window is
 * inclusive to the second (sold_at has no fraction).
 */
class PendingCashCopy
{
    public const WINDOW_MINUTES = 10;

    public function find(CashSession $session, User $user): ?Sale
    {
        $sale = Sale::query()
            ->notLegacy()
            ->where('cash_session_id', $session->id)
            ->where('user_id', $user->id)
            ->latest('sold_at')
            ->latest('id')
            ->first();

        if ($sale === null
            || $sale->isVoided()
            || $sale->sold_at->lt(now()->subMinutes(self::WINDOW_MINUTES)->startOfSecond())
            || ! $sale->printLogs()->where('type', PrintType::Customer)->exists()
            || $sale->hasCashCopyRecorded()) {
            return null;
        }

        return $sale;
    }
}
