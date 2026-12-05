<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;

/**
 * Range of the admin revenue panel (REP-01): like the reports, but it opens on
 * today (from = to = today, in the app timezone). A chosen range is kept.
 */
class DashboardRequest extends ReportRequest
{
    public function from(): CarbonImmutable
    {
        return $this->filled('from') ? parent::from() : now()->toImmutable()->startOfDay();
    }
}
