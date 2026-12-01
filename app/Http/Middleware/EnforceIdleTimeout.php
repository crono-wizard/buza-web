<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * AUT-06: closes an authenticated session after a role-based idle period
 * (config/buza.php idle_timeout). Every authenticated request counts as activity.
 */
class EnforceIdleTimeout
{
    public const SESSION_KEY = 'auth.last_activity_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $lastActivity = $request->session()->get(self::SESSION_KEY);
        $timeoutMinutes = config('buza.idle_timeout.'.$user->role->value);

        if ($lastActivity !== null && now()->getTimestamp() - $lastActivity > $timeoutMinutes * 60) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->with('status', 'Tu sesión se cerró por inactividad. Vuelve a iniciar sesión.');
        }

        $request->session()->put(self::SESSION_KEY, now()->getTimestamp());

        return $next($request);
    }
}
