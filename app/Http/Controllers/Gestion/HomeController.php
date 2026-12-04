<?php

namespace App\Http\Controllers\Gestion;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Gestion\Admin\DashboardController;
use App\Http\Controllers\Gestion\Pos\PosController;
use App\Services\Branches\BranchContext;

/**
 * GET /: the POS in Venta mode (POS-01), the dashboard in Administración (REP-01).
 */
class HomeController extends Controller
{
    public function __invoke(BranchContext $context): mixed
    {
        return $context->branch() === null
            ? app()->call([app(DashboardController::class), '__invoke'])
            : app()->call([app(PosController::class), 'index']);
    }
}
