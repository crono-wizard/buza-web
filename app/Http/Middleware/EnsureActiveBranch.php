<?php

namespace App\Http\Middleware;

use App\Services\Branches\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * branch.active: operation routes need an active branch (staff and admins in
 * Venta mode). ResolveBranchContext already validated it.
 */
class EnsureActiveBranch
{
    public function __construct(private BranchContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->context->branch() === null) {
            return redirect()->route('branch.select');
        }

        return $next($request);
    }
}
