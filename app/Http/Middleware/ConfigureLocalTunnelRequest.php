<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures local dev tunnels (Cloudflare Quick Tunnel, ngrok, localtunnel) serve
 * compiled /build assets over HTTPS even when a local loopback Vite hot file exists.
 */
class ConfigureLocalTunnelRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(['local', 'testing'])) {
            return $next($request);
        }

        $isTunnel = $this->isTunnelRequest($request);
        $previousHotFile = Vite::hotFile();
        $didDisableHot = false;
        $didForceHttps = false;

        if ($isTunnel && is_file(public_path('build/manifest.json')) && $this->isLoopbackHotFile($previousHotFile)) {
            Vite::useHotFile(storage_path('framework/vite-tunnel-disabled.hot'));
            $didDisableHot = true;
        }

        if ($this->shouldForceHttps($request, $isTunnel)) {
            URL::forceScheme('https');
            $didForceHttps = true;
        }

        try {
            return $next($request);
        } finally {
            if ($didDisableHot) {
                Vite::useHotFile($previousHotFile);
            }

            if ($didForceHttps && ! str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme(null);
            }
        }
    }

    private function isTunnelRequest(Request $request): bool
    {
        $host = strtolower($request->getHost());
        if ($this->isTunnelHostname($host)) {
            return true;
        }

        $forwardedHost = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Host', ''))[0]));
        if ($forwardedHost !== '' && $this->isTunnelHostname(explode(':', $forwardedHost)[0])) {
            return true;
        }

        return ! $this->isLocalDevHost($host)
            && ($request->headers->has('Cf-Ray') || $request->headers->has('CF-Connecting-IP'));
    }

    private function shouldForceHttps(Request $request, bool $isTunnel): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) $request->headers->get('X-Forwarded-Proto', ''))[0]));
        if ($forwardedProto === 'https') {
            return true;
        }

        if ($isTunnel && str_contains(strtolower((string) $request->headers->get('CF-Visitor', '')), '"https"')) {
            return true;
        }

        return $isTunnel && $this->isTunnelHostname(strtolower($request->getHost()));
    }

    private function isTunnelHostname(string $host): bool
    {
        return str_ends_with($host, '.trycloudflare.com')
            || str_ends_with($host, '.ngrok-free.app')
            || str_ends_with($host, '.ngrok.io')
            || str_ends_with($host, '.loca.lt');
    }

    private function isLocalDevHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.local');
    }

    private function isLoopbackHotFile(string $hotFilePath): bool
    {
        if (! is_file($hotFilePath)) {
            return false;
        }

        $hotUrl = trim((string) @file_get_contents($hotFilePath));
        $hotHost = trim(strtolower((string) parse_url($hotUrl, PHP_URL_HOST)), '[]');

        return in_array($hotHost, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true);
    }
}
