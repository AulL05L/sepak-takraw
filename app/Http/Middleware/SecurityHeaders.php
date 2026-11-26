<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Pasang header keamanan dasar pada setiap respons web.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), camera=(), microphone=()');

        if (! $response->headers->has('Content-Security-Policy')) {
            // Vite dev server hanya diizinkan di lingkungan local, supaya CSP
            // produksi tetap ketat. Lihat catatan CSP di docs/laporan-audit.md.
            $vite = app()->environment('local') ? ' http://localhost:5173 ws://localhost:5173' : '';

            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'".$vite.'; '.
                "script-src 'self'".$vite.'; '.
                "connect-src 'self'".$vite.'; '.
                "font-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
            );
        }

        return $response;
    }
}
