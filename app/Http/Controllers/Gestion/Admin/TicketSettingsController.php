<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Settings\UpdateTicketSettings;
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
    public function edit(Settings $settings): View
    {
        $ticket = $settings->ticket();

        return view('gestion.admin.settings.ticket', [
            'values' => array_map(fn (string $key) => $ticket[$key], UpdateTicketSettings::FIELDS),
        ]);
    }

    public function update(TicketSettingsRequest $request, UpdateTicketSettings $updateTicketSettings): RedirectResponse
    {
        $updateTicketSettings->handle($request->validated());

        return redirect()->route('admin.settings.ticket.edit')->with('status', 'Ajustes del ticket guardados.');
    }
}
