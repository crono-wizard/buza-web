<?php

namespace App\Events;

use App\Models\Sale;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ANU-03: a sale was voided. Dispatched after commit (future stock listener).
 */
class SaleVoided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Sale $sale) {}
}
