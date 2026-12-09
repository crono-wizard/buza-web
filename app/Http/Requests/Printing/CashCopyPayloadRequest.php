<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrintDriver;
use App\Services\Printing\EscPosTicketRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * P-48: the copia de caja asked again after a reload, with the device's
 * driver and paper feed (default when missing). Nothing is recorded.
 */
class CashCopyPayloadRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'driver' => ['required', 'string', Rule::enum(PrintDriver::class)],
            'feed' => ['nullable', 'integer', 'between:0,'.EscPosTicketRenderer::MAX_FEED],
        ];
    }

    public function driver(): PrintDriver
    {
        return PrintDriver::from($this->validated('driver'));
    }

    public function feed(): int
    {
        return (int) ($this->validated('feed') ?? EscPosTicketRenderer::DEFAULT_FEED);
    }
}
