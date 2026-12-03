<?php

namespace App\Actions\Fortify;

use Closure;
use Illuminate\Http\Request;

/**
 * Login pipeline stage: "remember me" is not offered. A remember cookie would
 * re-authenticate after the session expires and bypass the idle timeout (AUT-06).
 */
class DisableRememberMe
{
    public function handle(Request $request, Closure $next): mixed
    {
        $request->merge(['remember' => false]);

        return $next($request);
    }
}
