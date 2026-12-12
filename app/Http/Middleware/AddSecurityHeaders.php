<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menambahkan HTTP security headers standar pada respons aplikasi.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if (! $headers->has('X-Content-Type-Options')) {
            $headers->set('X-Content-Type-Options', 'nosniff');
        }
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if (! $headers->has('Permissions-Policy')) {
            $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        }
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->buildCsp());
        }

        return $response;
    }

    protected function buildCsp(): string
    {
        $localDev = app()->environment('local')
            ? ' http://localhost:* http://127.0.0.1:* ws://localhost:* ws://127.0.0.1:*'
            : '';

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.youtube.com https://s.ytimg.com https://www.tiktok.com{$localDev}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$localDev}",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data: blob: https: http:",
            "media-src 'self' blob: https:",
            "frame-src 'self' https://www.youtube.com https://www.youtube-nocookie.com https://www.tiktok.com",
            "connect-src 'self' https: wss:{$localDev}",
        ]);
    }
}
