<?php

namespace App\Actions\Printing;

use App\Enums\PrintDriver;
use App\Enums\PrintType;
use App\Models\PrintLog;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * P-48: records the copia de caja printed or skipped after the pause, once per
 * sale. The sale row is locked so two tabs cannot both record it; null when
 * it was already recorded (printed with the original, printed or skipped).
 */
class RecordCashCopy
{
    public function __construct(private RecordPrint $recordPrint) {}

    public function handle(User $user, Sale $sale, PrintType $type, PrintDriver $driver): ?PrintLog
    {
        return DB::transaction(function () use ($user, $sale, $type, $driver) {
            Sale::query()->whereKey($sale->id)->lockForUpdate()->sole();

            if ($sale->hasCashCopyRecorded()) {
                return null;
            }

            return $this->recordPrint->handle($user, $sale, $type, $driver);
        });
    }
}
