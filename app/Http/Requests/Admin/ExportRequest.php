<?php

namespace App\Http\Requests\Admin;

use App\Services\Reports\SalesCsvExporter;
use Illuminate\Validation\Rule;

/**
 * REP-07: CSV type (ventas | dias), period and branch.
 */
class ExportRequest extends ReportRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tipo' => ['required', 'string', Rule::in(array_keys(SalesCsvExporter::TYPES))],
        ];
    }

    public function type(): string
    {
        return (string) $this->validated('tipo');
    }
}
