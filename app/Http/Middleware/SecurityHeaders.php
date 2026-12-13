<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $scriptSources = "'self' 'nonce-{$nonce}'";
        $styleSources = "'self' 'unsafe-inline' https://fonts.googleapis.com";
        $connectSources = "'self'";

        if (app()->environment('local')) {
            $scriptSources .= ' http://127.0.0.1:5173';
            $styleSources .= ' http://127.0.0.1:5173';
            $connectSources .= ' http://127.0.0.1:5173 ws://127.0.0.1:5173';
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src {$scriptSources}; style-src {$styleSources}; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src {$connectSources}; frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
        );
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=15552000; includeSubDomains');
        }

        return $response;
    }
}
