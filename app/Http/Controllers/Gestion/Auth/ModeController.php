<?php

namespace App\Http\Controllers\Gestion\Auth;

use App\Actions\Auth\SwitchToAdminMode;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * AUT-05: back to Administración mode. Venta mode is entered from /sucursal.
 */
class ModeController extends Controller
{
    public function __invoke(Request $request, SwitchToAdminMode $switchToAdminMode): RedirectResponse
    {
        $switchToAdminMode->handle($request->user());
        $request->session()->regenerate();

        return redirect()->route('gestion.home')->with('status', 'Estás en modo Administración.');
    }
}
