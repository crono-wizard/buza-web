<?php

namespace App\Actions\Printing;

use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Models\CashSession;
use App\Models\PrintLog;
use App\Models\Sale;
use App\Models\User;

/**
 * TIC-04: records a print of a sale or a corte with user, driver and date.
 */
class RecordPrint
{
    public function handle(User $user, Sale|CashSession $subject, PrintType $type, PrintDriver $driver): PrintLog
    {
        return PrintLog::create([
            'type' => $type,
            'driver' => $driver,
            'sale_id' => $subject instanceof Sale ? $subject->id : null,
            'cash_session_id' => $subject instanceof CashSession ? $subject->id : null,
            'user_id' => $user->id,
        ]);
    }
}
