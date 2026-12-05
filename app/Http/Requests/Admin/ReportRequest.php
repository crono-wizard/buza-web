<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Date range and branch of the reports and lists of the administration.
 * Default: the current month, all branches (REP-01).
 */
class ReportRequest extends FormRequest
{
    public const MAX_DAYS = 366;

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'include_legacy' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['from' => 'desde', 'to' => 'hasta'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isEmpty() && $this->from()->diffInDays($this->to()) >= self::MAX_DAYS) {
                $validator->errors()->add('to', 'El rango no puede pasar de un año.');
            }
        }];
    }

    public function from(): CarbonImmutable
    {
        $from = $this->input('from');

        return $from ? CarbonImmutable::createFromFormat('Y-m-d', $from)->startOfDay() : now()->toImmutable()->startOfMonth();
    }

    public function to(): CarbonImmutable
    {
        $to = $this->input('to');

        return $to ? CarbonImmutable::createFromFormat('Y-m-d', $to)->startOfDay() : now()->toImmutable()->startOfDay();
    }

    public function branchId(): ?int
    {
        return $this->filled('branch_id') ? (int) $this->input('branch_id') : null;
    }

    /** REP-06 (P-45): "Incluir ventas legacy", on unless the form sends it off. */
    public function includeLegacy(): bool
    {
        return ! $this->has('include_legacy') || $this->boolean('include_legacy');
    }
}
