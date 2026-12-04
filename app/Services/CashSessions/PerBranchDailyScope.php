<?php

namespace App\Services\CashSessions;

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Current rule (CAJ-03): one session per branch per calendar day (evening
 * shift, closes before midnight).
 */
class PerBranchDailyScope implements CashSessionScope
{
    public function key(Branch $branch, User $user): string
    {
        return "branch:{$branch->id}";
    }

    public function businessDate(CarbonImmutable $now): CarbonImmutable
    {
        return $now->startOfDay();
    }
}
