<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PosSettingsRequest;
use App\Services\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * POS-05: staff discount cap.
 */
class PosSettingsController extends Controller
{
    public function edit(Settings $settings): View
    {
        return view('gestion.admin.settings.pos', ['discountMaxPercent' => $settings->discountMaxPercent()]);
    }

    public function update(PosSettingsRequest $request, Settings $settings): RedirectResponse
    {
        $value = $request->validated('discount_max_percent');
        $settings->put(Settings::POS_DISCOUNT_MAX_PERCENT, $value === null ? null : (int) $value);

        return redirect()->route('admin.settings.pos.edit')->with('status', 'Ajustes del punto de venta guardados.');
    }
}
