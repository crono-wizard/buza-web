<?php

namespace App\Http\Middleware;

use App\Actions\Auth\SelectActiveBranch;
use App\Models\Branch;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Last of gestion.session (docs/arquitectura.md §5). On every request:
 *
 * 1. Hydrates the active branch from the session and revalidates it: it must
 *    still exist, be active and, for staff, be assigned. Otherwise it is dropped.
 * 2. AUT-04, staff only (they always work in a branch): with no valid branch,
 *    none assigned → session closed with a message; one → chosen automatically;
 *    several → branch selection screen.
 *
 * Admins without a branch are in Administración mode (AUT-05). No-op for guests.
 */
class ResolveBranchContext
{
    /** Reachable by staff before a branch is chosen. */
    private const ROUTES_WITHOUT_BRANCH = [
        'branch.select',
        'branch.select.store',
        'logout',
        'password.change',
        'user-password.update',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'two-factor.*',
        'trusted-devices.*',
    ];

    public function __construct(
        private BranchContext $context,
        private SelectActiveBranch $selectActiveBranch,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            $this->context->hydrate(null);

            return $next($request);
        }

        $this->hydrate($user);

        if ($user->isAdmin() || $this->context->branch() !== null) {
            return $next($request);
        }

        $branches = $user->availableBranches()->limit(2)->get();

        if ($branches->isEmpty()) {
            return $this->reject($request);
        }

        if ($branches->count() === 1) {
            $this->selectActiveBranch->handle($user, $branches->first());

            return $next($request);
        }

        return $request->routeIs(...self::ROUTES_WITHOUT_BRANCH)
            ? $next($request)
            : redirect()->route('branch.select');
    }

    private function hydrate(User $user): void
    {
        $id = $this->context->storedBranchId();
        $branch = $id === null ? null : Branch::find($id);

        if ($branch !== null && $user->canUseBranch($branch)) {
            $this->context->hydrate($branch);

            return;
        }

        $this->context->hydrate(null);

        if ($id !== null) {
            // Deactivated, unassigned or tampered with: back to choosing.
            $this->context->clear();
            session()->flash('status', 'La sucursal activa ya no está disponible. Elige otra.');
        }
    }

    private function reject(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('status', 'No tienes una sucursal asignada. Contacta al administrador.');
    }
}
