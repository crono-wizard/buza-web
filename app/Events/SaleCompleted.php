<?php

namespace App\Events;

use App\Models\Sale;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * POS-07: a sale was stored. Dispatched after commit (future stock listener).
 */
class SaleCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Sale $sale) {}
}
