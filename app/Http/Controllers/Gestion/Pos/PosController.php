<?php

namespace App\Http\Controllers\Gestion\Pos;

use App\Actions\Sales\CompleteSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StoreSaleRequest;
use App\Models\Sale;
use App\Services\Branches\BranchContext;
use App\Services\CashSessions\CurrentCashSession;
use App\Services\Printing\PendingCashCopy;
use App\Services\Sales\FolioGenerator;
use App\Services\Sales\PosCatalog;
use App\Services\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * POS-01..11: the sale screen of the active branch, and the sale confirmation
 * (JSON, for the posOrder component). The screen carries the copia de caja
 * still pending after a reload (P-48).
 */
class PosController extends Controller
{
    public function index(BranchContext $context, CurrentCashSession $sessions, PosCatalog $catalog, Settings $settings, PendingCashCopy $pendingCopy): View
    {
        $branch = $context->branch();
        $user = request()->user();
        $session = $sessions->find($branch, $user);

        if ($session === null || $session->isStale()) {
            return view('pos.closed', [
                'branch' => $branch,
                'stale' => $session,
                'todayClosed' => $session === null ? $sessions->today($branch, $user) : null,
            ]);
        }

        return view('pos.index', [
            'branch' => $branch,
            'session' => $session,
            'posData' => [
                ...$catalog->forBranch($branch),
                'discountCap' => $user->isAdmin() ? null : $settings->discountMaxPercent(),
                'idempotencyKey' => (string) Str::uuid(),
                'nextFolio' => FolioGenerator::format($branch->code, $branch->fresh()->last_folio_number + 1),
                'storeUrl' => route('pos.sales.store'),
                'pendingCopy' => $this->pendingCopy($pendingCopy->find($session, $user)),
            ],
        ]);
    }

    /** @return array<string, string|null>|null */
    private function pendingCopy(?Sale $sale): ?array
    {
        return $sale === null ? null : [
            'folio' => $sale->folio,
            'total' => $sale->total,
            'change' => $sale->change()?->toDecimal(),
            'copyUrl' => route('pos.sales.prints.copy', $sale),
            'copyPayloadUrl' => route('pos.sales.prints.copy.show', $sale),
        ];
    }

    public function store(StoreSaleRequest $request, BranchContext $context, CompleteSale $completeSale): JsonResponse
    {
        $branch = $context->branch();
        $sale = $completeSale->handle($request->user(), $branch, $request->toInput());

        return response()->json([
            'folio' => $sale->folio,
            'total' => $sale->total,
            'change' => $sale->change()?->toDecimal(),
            'ticketUrl' => route('pos.sales.ticket', $sale),
            'printUrl' => route('pos.sales.prints.store', $sale),
            'copyUrl' => route('pos.sales.prints.copy', $sale),
            'saleUrl' => route('pos.sales.show', $sale),
            'nextKey' => (string) Str::uuid(),
            'nextFolio' => FolioGenerator::format($branch->code, $branch->fresh()->last_folio_number + 1),
        ], $sale->wasRecentlyCreated ? 201 : 200);
    }
}
