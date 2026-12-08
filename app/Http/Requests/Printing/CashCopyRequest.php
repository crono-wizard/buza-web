<?php

namespace App\Http\Requests\Printing;

use App\Enums\PrintDriver;
use App\Enums\PrintType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What became of the copia de caja after the pause (P-48): printed or
 * skipped, and with which driver.
 */
class CashCopyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', Rule::in(['printed', 'skipped'])],
            'driver' => ['required', 'string', Rule::enum(PrintDriver::class)],
        ];
    }

    public function type(): PrintType
    {
        return $this->validated('outcome') === 'printed' ? PrintType::CashCopy : PrintType::CashCopySkipped;
    }

    public function driver(): PrintDriver
    {
        return PrintDriver::from($this->validated('driver'));
    }
}
