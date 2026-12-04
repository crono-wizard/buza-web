<?php

namespace App\Services\CashSessions;

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * CAJ-07: the cash session rule, in one place (arquitectura §7.3). The scope
 * key decides which sessions exclude each other (one open, one per day).
 */
interface CashSessionScope
{
    public function key(Branch $branch, User $user): string;

    public function businessDate(CarbonImmutable $now): CarbonImmutable;
}
