<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TicketSettingsRequest;
use App\Services\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * TIC-01, P-18: texts and fiscal data of the customer ticket.
 */
class TicketSettingsController extends Controller
{
    private const FIELDS = [
        'footer' => Settings::TICKET_FOOTER,
        'legal_text' => Settings::TICKET_LEGAL_TEXT,
        'business_name' => Settings::TICKET_BUSINESS_NAME,
        'tax_id' => Settings::TICKET_TAX_ID,
    ];

    public function edit(Settings $settings): View
    {
        $ticket = $settings->ticket();

        return view('gestion.admin.settings.ticket', [
            'values' => array_map(fn (string $key) => $ticket[$key], self::FIELDS),
        ]);
    }

    public function update(TicketSettingsRequest $request, Settings $settings): RedirectResponse
    {
        foreach (self::FIELDS as $field => $key) {
            $value = $request->validated($field);
            $settings->put($key, $value === null || trim($value) === '' ? null : trim($value));
        }

        return redirect()->route('admin.settings.ticket.edit')->with('status', 'Ajustes del ticket guardados.');
    }
}
