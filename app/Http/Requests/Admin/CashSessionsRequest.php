<?php

namespace App\Http\Requests\Admin;

use App\Services\Reports\CashSessionsReport;
use Illuminate\Validation\Rule;

/**
 * REP-04: period, branch and "only with difference / only adjusted".
 */
class CashSessionsRequest extends ReportRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'filter' => ['nullable', 'string', Rule::in(array_keys(CashSessionsReport::FILTERS))],
        ];
    }

    public function filter(): ?string
    {
        return $this->filled('filter') ? (string) $this->input('filter') : null;
    }
}
