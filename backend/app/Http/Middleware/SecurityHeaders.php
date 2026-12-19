<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité des réponses de l'API (le HSTS relève du reverse proxy HTTPS, cf. ARCHITECTURE §10).
 * Global (et non limité au groupe `api`) pour couvrir aussi les 404 et 405 de /api/v1.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api/*')) {
            return $response;
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        if ($request->user() !== null || in_array($response->getStatusCode(), [401, 403], true)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
