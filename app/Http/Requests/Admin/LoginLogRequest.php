<?php

namespace App\Http\Requests\Admin;

use App\Enums\LoginEvent;
use Illuminate\Validation\Rule;

/**
 * BIT-03: filters of the access log (login_logs): date range, branch, user
 * and event.
 */
class LoginLogRequest extends ReportRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'event' => ['nullable', 'string', Rule::enum(LoginEvent::class)],
        ];
    }

    public function userId(): ?int
    {
        return $this->filled('user_id') ? (int) $this->input('user_id') : null;
    }

    public function event(): ?LoginEvent
    {
        return $this->filled('event') ? LoginEvent::from((string) $this->input('event')) : null;
    }
}
