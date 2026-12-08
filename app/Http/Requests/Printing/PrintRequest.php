<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrintDriver;
use App\Enums\PrintJobType;
use App\Services\Printing\EscPosTicketRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A print request from a device: which job, with which driver (TIC-07) and
 * the device's paper feed in lines (P-48; default when missing). The allowed
 * jobs depend on the subject (sale or corte).
 */
class PrintRequest extends FormRequest
{
    public function rules(): array
    {
        $jobs = $this->routeIs('pos.cash.prints.store', 'admin.cash-sessions.prints.store')
            ? [PrintJobType::CashReport->value]
            : [PrintJobType::Original->value, PrintJobType::Customer->value, PrintJobType::Reprint->value];

        return [
            'job' => ['required', 'string', Rule::in($jobs)],
            'driver' => ['required', 'string', Rule::enum(PrintDriver::class)],
            'feed' => ['nullable', 'integer', 'between:0,'.EscPosTicketRenderer::MAX_FEED],
        ];
    }

    public function job(): PrintJobType
    {
        return PrintJobType::from($this->validated('job'));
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
