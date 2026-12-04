<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every response of both domains (docs/arquitectura.md §10, §10.1).
 */
class SecurityHeaders
{
    /** Base CSP: Alpine runs with the CSP build, Tailwind is static CSS (no inline code). */
    private const CSP = [
        'default-src' => ["'self'"],
        'script-src' => ["'self'"],
        'style-src' => ["'self'"],
        'img-src' => ["'self'", 'data:'],
        'connect-src' => ["'self'"],
        'object-src' => ["'none'"],
        'frame-ancestors' => ["'none'"],
        'form-action' => ["'self'"],
        'base-uri' => ["'self'"],
    ];

    /** One year; without includeSubDomains/preload so it stays reversible per host. */
    private const HSTS = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        // Ticket pages (HtmlTicketRenderer) are printed from a same-origin hidden iframe (§8.2).
        $sameOriginFrame = $headers->get('X-Frame-Options') === 'SAMEORIGIN';
        $headers->set('X-Frame-Options', $sameOriginFrame ? 'SAMEORIGIN' : 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', self::HSTS);
        }

        if (! $this->isDebugErrorPage($response)) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($sameOriginFrame));
        }

        return $response;
    }

    /**
     * Laravel's debug page for server errors needs inline code. Only with APP_DEBUG,
     * which is never enabled in production.
     */
    private function isDebugErrorPage(Response $response): bool
    {
        return config('app.debug')
            && $response->getStatusCode() >= 500
            && ($response->exception ?? null) !== null;
    }

    private function contentSecurityPolicy(bool $sameOriginFrame): string
    {
        $directives = self::CSP;

        if ($sameOriginFrame) {
            $directives['frame-ancestors'] = ["'self'"];
        }

        // Local `npm run dev`: allow the Vite dev server and the styles it injects.
        if (app()->isLocal() && Vite::isRunningHot()) {
            $origin = rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');
            $socket = preg_replace('/^http/', 'ws', $origin);

            $directives['script-src'][] = $origin;
            $directives['style-src'][] = $origin;
            $directives['style-src'][] = "'unsafe-inline'";
            $directives['img-src'][] = $origin;
            $directives['connect-src'][] = $origin;
            $directives['connect-src'][] = $socket;
        }

        return collect($directives)
            ->map(fn (array $sources, string $directive) => $directive.' '.implode(' ', $sources))
            ->implode('; ');
    }
}
