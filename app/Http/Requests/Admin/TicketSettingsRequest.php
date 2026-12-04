<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TIC-01, P-18: ticket footer, legal text and optional fiscal data.
 */
class TicketSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('tax_id'))) {
            $this->merge(['tax_id' => mb_strtoupper(trim($this->input('tax_id')))]);
        }
    }

    public function rules(): array
    {
        return [
            'footer' => ['nullable', 'string', 'max:120'],
            'legal_text' => ['nullable', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:120'],
            'tax_id' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u'],
        ];
    }

    public function attributes(): array
    {
        return [
            'footer' => 'mensaje de despedida',
            'legal_text' => 'leyenda legal',
            'business_name' => 'razón social',
            'tax_id' => 'RFC',
        ];
    }

    public function messages(): array
    {
        return ['tax_id.regex' => 'El RFC debe tener 12 o 13 caracteres (por ejemplo, XAXX010101000).'];
    }
}
