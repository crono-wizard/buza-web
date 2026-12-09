<?php

use App\Http\Controllers\Auth\TrustedDeviceController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\Gestion\Admin\ActivityLogController;
use App\Http\Controllers\Gestion\Admin\ApplyBasePriceController;
use App\Http\Controllers\Gestion\Admin\BranchController;
use App\Http\Controllers\Gestion\Admin\BranchPriceController;
use App\Http\Controllers\Gestion\Admin\CashPrintController as AdminCashPrintController;
use App\Http\Controllers\Gestion\Admin\CashSessionController as AdminCashSessionController;
use App\Http\Controllers\Gestion\Admin\CategoryController;
use App\Http\Controllers\Gestion\Admin\LoginLogController;
use App\Http\Controllers\Gestion\Admin\PosSettingsController;
use App\Http\Controllers\Gestion\Admin\PriceController;
use App\Http\Controllers\Gestion\Admin\ProductController;
use App\Http\Controllers\Gestion\Admin\ReportController;
use App\Http\Controllers\Gestion\Admin\SaleController as AdminSaleController;
use App\Http\Controllers\Gestion\Admin\SalePrintController as AdminSalePrintController;
use App\Http\Controllers\Gestion\Admin\SecuritySettingsController;
use App\Http\Controllers\Gestion\Admin\SizeController;
use App\Http\Controllers\Gestion\Admin\TicketSettingsController;
use App\Http\Controllers\Gestion\Admin\ToppingController;
use App\Http\Controllers\Gestion\Admin\UserController;
use App\Http\Controllers\Gestion\Admin\UserPasswordResetController;
use App\Http\Controllers\Gestion\Admin\UserStatusController;
use App\Http\Controllers\Gestion\Admin\UserTwoFactorResetController;
use App\Http\Controllers\Gestion\Auth\BranchSelectionController;
use App\Http\Controllers\Gestion\Auth\ModeController;
use App\Http\Controllers\Gestion\HomeController;
use App\Http\Controllers\Gestion\Pos\CashMovementController;
use App\Http\Controllers\Gestion\Pos\CashPrintController;
use App\Http\Controllers\Gestion\Pos\CashSessionController;
use App\Http\Controllers\Gestion\Pos\PosController;
use App\Http\Controllers\Gestion\Pos\SaleController;
use App\Http\Controllers\Gestion\Pos\SalePrintController;
use App\Http\Controllers\Gestion\PrinterSettingsController;
use App\Http\Controllers\RobotsController;
use App\Models\CashSession;
use App\Models\Sale;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Management app routes (GESTION_DOMAIN)
|--------------------------------------------------------------------------
|
| Authentication routes (login, logout, 2FA, password change) are registered
| by Fortify on this same domain (config/fortify.php).
|
*/

// Admin routes read cash sessions and sales of any branch, explicitly.
Route::bind('anyCashSession', fn (string $id) => CashSession::acrossBranches()->findOrFail((int) $id));
Route::bind('anySale', fn (string $id) => Sale::acrossBranches()->findOrFail((int) $id));
// P-45: the POS never shows a legacy sale (no cash session; read only, admin only).
Route::bind('sale', fn (string $id) => Sale::notLegacy()->findOrFail((int) $id));

Route::get('/robots.txt', [RobotsController::class, 'gestion'])->name('gestion.robots');

Route::middleware(['auth', 'gestion.session'])->group(function () {
    // The POS in Venta mode (POS-01), the dashboard in Administración (REP-01).
    Route::get('/', HomeController::class)->name('gestion.home');

    // Active branch (AUT-04) and modes (AUT-05). An admin enters Venta by choosing a branch.
    Route::get('/sucursal', [BranchSelectionController::class, 'show'])->name('branch.select');
    Route::post('/sucursal', [BranchSelectionController::class, 'store'])->name('branch.select.store');
    Route::post('/modo/administracion', ModeController::class)->middleware('role:admin')->name('mode.admin');

    // Own password change (AUT-07) and required change of a temporary one (AUT-08).
    // The form submits to Fortify's PUT /user/password (user-password.update).
    Route::view('/contrasena', 'auth.change-password')->name('password.change');

    Route::get('/seguridad/2fa', TwoFactorSetupController::class)
        ->middleware('password.confirm')
        ->name('two-factor.setup');

    // Trusted devices for the two-factor challenge (P-29), listed on /seguridad/2fa.
    Route::middleware('password.confirm')->group(function () {
        Route::delete('/seguridad/dispositivos', [TrustedDeviceController::class, 'destroyAll'])
            ->name('trusted-devices.destroy-all');
        Route::delete('/seguridad/dispositivos/{trustedDevice}', [TrustedDeviceController::class, 'destroy'])
            ->middleware('can:delete,trustedDevice')
            ->name('trusted-devices.destroy');
    });

    // Device print settings (TIC-08): the driver lives in the device's localStorage.
    Route::get('/impresion', [PrinterSettingsController::class, 'show'])->name('printing.settings');
    Route::get('/impresion/prueba', [PrinterSettingsController::class, 'test'])->name('printing.test');
});

/*
| Operación: Venta mode in the active branch (docs/arquitectura.md §4.2). Models
| bound here go through BranchScope: another branch is a 404.
*/
Route::middleware(['auth', 'gestion.session', 'branch.active', 'mode:sale'])->group(function () {
    Route::post('/ventas', [PosController::class, 'store'])->name('pos.sales.store');
    Route::get('/ventas', [SaleController::class, 'index'])->name('pos.sales.index');
    Route::get('/ventas/{sale}', [SaleController::class, 'show'])->name('pos.sales.show');
    Route::get('/ventas/{sale}/ticket', [SalePrintController::class, 'show'])->name('pos.sales.ticket');
    Route::post('/ventas/{sale}/impresiones', [SalePrintController::class, 'store'])->name('pos.sales.prints.store');
    Route::get('/ventas/{sale}/impresiones/copia', [SalePrintController::class, 'copyPayload'])->name('pos.sales.prints.copy.show');
    Route::post('/ventas/{sale}/impresiones/copia', [SalePrintController::class, 'copy'])->name('pos.sales.prints.copy');
    Route::post('/ventas/{sale}/anular', [SaleController::class, 'void'])->name('pos.sales.void');

    Route::get('/caja', [CashSessionController::class, 'current'])->name('pos.cash.current');
    Route::post('/caja/abrir', [CashSessionController::class, 'open'])->name('pos.cash.open');
    Route::post('/caja/cerrar', [CashSessionController::class, 'close'])->name('pos.cash.close');
    Route::post('/caja/movimientos', CashMovementController::class)->name('pos.cash.movements.store');
    Route::get('/caja/historial', [CashSessionController::class, 'history'])->name('pos.cash.history');
    Route::get('/caja/{cashSession}', [CashSessionController::class, 'show'])->name('pos.cash.show');
    Route::get('/caja/{cashSession}/corte', [CashPrintController::class, 'show'])->name('pos.cash.print');
    Route::post('/caja/{cashSession}/impresiones', [CashPrintController::class, 'store'])->name('pos.cash.prints.store');
});

/*
| Administración: admins in Administración mode only (docs/arquitectura.md §4.2).
*/
Route::middleware(['auth', 'gestion.session', 'role:admin', 'mode:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // SUC-01, SUC-02: no destroy, branches are deactivated.
        Route::resource('sucursales', BranchController::class)
            ->except(['show', 'destroy'])
            ->parameters(['sucursales' => 'branch'])
            ->names('branches');

        // USR-01..USR-04, USR-06: no destroy, users are deactivated.
        Route::resource('usuarios', UserController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'user'])
            ->names('users');
        Route::patch('usuarios/{user}/estado', UserStatusController::class)->name('users.status');
        Route::post('usuarios/{user}/restablecer-contrasena', UserPasswordResetController::class)->name('users.reset-password');
        Route::post('usuarios/{user}/quitar-2fa', UserTwoFactorResetController::class)->name('users.reset-two-factor');

        // Catálogo (CAT-01..05): no destroy, items are deactivated.
        Route::resource('categorias', CategoryController::class)
            ->except(['show', 'destroy'])->parameters(['categorias' => 'category'])->names('categories');
        Route::resource('productos', ProductController::class)
            ->except(['show', 'destroy'])->parameters(['productos' => 'product'])->names('products');
        Route::resource('tamanos', SizeController::class)
            ->except(['show', 'destroy'])->parameters(['tamanos' => 'size'])->names('sizes');
        Route::resource('toppings', ToppingController::class)
            ->except(['show', 'destroy'])->names('toppings');

        // Precios (PRE-01..05).
        Route::get('precios', [PriceController::class, 'edit'])->name('prices.edit');
        Route::put('precios', [PriceController::class, 'update'])->name('prices.update');
        Route::post('precios/aplicar-base', ApplyBasePriceController::class)->name('prices.apply-base');
        Route::get('precios/sucursales/{branch}', [BranchPriceController::class, 'edit'])->name('branch-prices.edit');
        Route::put('precios/sucursales/{branch}', [BranchPriceController::class, 'update'])->name('branch-prices.update');

        // Cajas y ventas de todas las sucursales (CAJ-03, CAJ-08, ANU-02, REP-04).
        Route::get('cajas', [AdminCashSessionController::class, 'index'])->name('cash-sessions.index');
        Route::get('cajas/{anyCashSession}', [AdminCashSessionController::class, 'show'])->name('cash-sessions.show');
        Route::get('cajas/{anyCashSession}/corte', [AdminCashPrintController::class, 'show'])->name('cash-sessions.print');
        Route::post('cajas/{anyCashSession}/impresiones', [AdminCashPrintController::class, 'store'])->name('cash-sessions.prints.store');
        Route::post('cajas/{anyCashSession}/reabrir', [AdminCashSessionController::class, 'reopen'])->name('cash-sessions.reopen');
        Route::get('ventas', [AdminSaleController::class, 'index'])->name('sales.index');
        Route::get('ventas/{anySale}', [AdminSaleController::class, 'show'])->name('sales.show');
        Route::get('ventas/{anySale}/ticket', [AdminSalePrintController::class, 'show'])->name('sales.ticket');
        Route::post('ventas/{anySale}/impresiones', [AdminSalePrintController::class, 'store'])->name('sales.prints.store');
        Route::post('ventas/{anySale}/anular', [AdminSaleController::class, 'void'])->name('sales.void');

        // Ajustes del punto de venta (POS-05).
        Route::get('ajustes/pos', [PosSettingsController::class, 'edit'])->name('settings.pos.edit');
        Route::put('ajustes/pos', [PosSettingsController::class, 'update'])->name('settings.pos.update');

        // Ticket texts and fiscal data (TIC-01, P-18).
        Route::get('ajustes/ticket', [TicketSettingsController::class, 'edit'])->name('settings.ticket.edit');
        Route::put('ajustes/ticket', [TicketSettingsController::class, 'update'])->name('settings.ticket.update');

        // Two-factor for admins, required or optional (AUT-03, P-44): recent password confirmation.
        Route::middleware('password.confirm')->group(function () {
            Route::get('ajustes/seguridad', [SecuritySettingsController::class, 'edit'])->name('settings.security.edit');
            Route::put('ajustes/seguridad', [SecuritySettingsController::class, 'update'])->name('settings.security.update');
        });

        // Reports (REP-03, REP-05, REP-07). REP-01/02 is the panel; REP-04 is cajas.
        Route::get('reportes', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reportes/productos', [ReportController::class, 'products'])->name('reports.products');
        Route::get('reportes/descuentos', [ReportController::class, 'discounts'])->name('reports.discounts');
        Route::get('reportes/exportar', [ReportController::class, 'export'])->name('reports.export');

        // Activity and access logs (BIT-03).
        Route::get('bitacora/actividad', [ActivityLogController::class, 'index'])->name('activity.index');
        Route::get('bitacora/accesos', [LoginLogController::class, 'index'])->name('logins.index');
    });
