<?php

namespace App\Actions\Printing;

use App\Enums\ActivityAction;
use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Models\CashSession;
use App\Models\PrintLog;
use App\Models\Sale;
use App\Models\User;
use App\Services\Audit\ActivityLogger;

/**
 * TIC-04: records a print of a sale or a corte with user, driver and date.
 */
class RecordPrint
{
    public function __construct(private ActivityLogger $activity) {}

    public function handle(User $user, Sale|CashSession $subject, PrintType $type, PrintDriver $driver): PrintLog
    {
        // BIT-01: a reprint of a sale ticket also goes to the activity log.
        if ($subject instanceof Sale && $type === PrintType::Reprint) {
            $this->activity->log(ActivityAction::SaleReprinted, $subject, ['folio' => $subject->folio, 'driver' => $driver->value], $user);
        }

        return PrintLog::create([
            'type' => $type,
            'driver' => $driver,
            'sale_id' => $subject instanceof Sale ? $subject->id : null,
            'cash_session_id' => $subject instanceof CashSession ? $subject->id : null,
            'user_id' => $user->id,
        ]);
    }
}
