<?php

namespace App\Http\Requests\Admin;

use App\Enums\ActivityAction;
use Illuminate\Validation\Rule;

/**
 * BIT-03: filters of the activity log: date range and branch (ReportRequest),
 * user, entity (the part of the action before the dot) and action.
 */
class ActivityLogRequest extends ReportRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'entity' => ['nullable', 'string', Rule::in(array_keys(ActivityAction::ENTITIES))],
            'action' => ['nullable', 'string', Rule::enum(ActivityAction::class)],
        ];
    }

    public function userId(): ?int
    {
        return $this->filled('user_id') ? (int) $this->input('user_id') : null;
    }

    public function entity(): ?string
    {
        return $this->filled('entity') ? (string) $this->input('entity') : null;
    }

    public function action(): ?ActivityAction
    {
        return $this->filled('action') ? ActivityAction::from((string) $this->input('action')) : null;
    }
}
