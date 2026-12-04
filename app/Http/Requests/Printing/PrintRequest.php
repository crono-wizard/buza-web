<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrintDriver;
use App\Enums\PrintJobType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A print request from a device: which job and with which driver (TIC-07).
 * The allowed jobs depend on the subject (sale or corte).
 */
class PrintRequest extends FormRequest
{
    public function rules(): array
    {
        $jobs = $this->routeIs('pos.cash.prints.store', 'admin.cash-sessions.prints.store')
            ? [PrintJobType::CashReport->value]
            : [PrintJobType::Original->value, PrintJobType::Reprint->value];

        return [
            'job' => ['required', 'string', Rule::in($jobs)],
            'driver' => ['required', 'string', Rule::enum(PrintDriver::class)],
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
}
