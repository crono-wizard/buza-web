<?php

namespace App\Http\Middleware;

use App\Enums\AppMode;
use App\Services\Branches\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * mode:admin | mode:sale (AUT-05). In the wrong mode the user goes home with a
 * notice instead of an error: it is a navigation slip, not an attack.
 */
class EnsureMode
{
    public function __construct(private BranchContext $context) {}

    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $required = AppMode::from($mode);

        if ($this->context->mode() !== $required) {
            return redirect()->route('gestion.home')
                ->with('status', "Esta sección es del modo {$required->label()}.");
        }

        return $next($request);
    }
}
