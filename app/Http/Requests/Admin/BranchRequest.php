<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SUC-01 fields of a branch (create and edit). Folio counters and the slug are
 * never taken from the form. Access is limited by the route group (role:admin).
 */
class BranchRequest extends FormRequest
{
    public const OPENING_HOURS_ROWS = 4;

    protected function prepareForValidation(): void
    {
        $code = strtoupper(trim((string) $this->input('code')));
        $series = strtoupper(trim((string) $this->input('manual_folio_series')));

        $this->merge([
            'code' => $code,
            // SUC-01: default series <code>-M.
            'manual_folio_series' => $series === '' && $code !== '' ? $code.'-M' : $series,
            'is_active' => $this->boolean('is_active'),
            'show_on_website' => $this->boolean('show_on_website'),
            'opening_hours' => $this->filledOpeningHours(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $branch = $this->route('branch');
        $ignore = $branch instanceof Branch ? $branch->id : null;

        return [
            'code' => ['required', 'regex:/^[A-Z]{3}$/', Rule::unique('branches', 'code')->ignore($ignore)],
            'name' => ['required', 'string', 'max:100'],
            'manual_folio_series' => ['required', 'regex:/^[A-Z0-9-]{1,10}$/', Rule::unique('branches', 'manual_folio_series')->ignore($ignore)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'map_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'opening_hours' => ['array', 'max:'.self::OPENING_HOURS_ROWS],
            'opening_hours.*.days' => ['required', 'string', 'max:30'],
            'opening_hours.*.from' => ['required', 'date_format:H:i'],
            'opening_hours.*.to' => ['required', 'date_format:H:i'],
            'ticket_paper_width' => ['required', 'integer', Rule::in(Branch::PAPER_WIDTHS)],
            'sort_order' => ['required', 'integer', 'between:0,65535'],
            'is_active' => ['boolean'],
            'show_on_website' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'opening_hours.*.days' => 'días',
            'opening_hours.*.from' => 'hora de apertura',
            'opening_hours.*.to' => 'hora de cierre',
        ];
    }

    /**
     * Form rows with something typed; fully empty rows are ignored.
     *
     * @return list<array<string, mixed>>
     */
    private function filledOpeningHours(): array
    {
        $rows = $this->input('opening_hours');

        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)
            ->filter(fn ($row) => is_array($row) && collect($row)->filter(fn ($value) => filled($value))->isNotEmpty())
            ->map(fn (array $row) => [
                'days' => trim((string) ($row['days'] ?? '')),
                'from' => (string) ($row['from'] ?? ''),
                'to' => (string) ($row['to'] ?? ''),
            ])
            ->values()
            ->all();
    }
}
