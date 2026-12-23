<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class LocalTunnelViteFallbackTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tunnel_request_bypasses_loopback_hot_file_and_serves_https_build_assets(): void
    {
        $hotPath = public_path('hot');
        $hadHot = is_file($hotPath);
        $originalHot = $hadHot ? file_get_contents($hotPath) : null;

        $manifestPath = public_path('build/manifest.json');
        $hadManifest = is_file($manifestPath);
        $manifestDir = dirname($manifestPath);

        try {
            if (! $hadManifest) {
                if (! is_dir($manifestDir)) {
                    mkdir($manifestDir, 0755, true);
                }
                file_put_contents($manifestPath, json_encode([
                    'resources/js/spa.js' => ['file' => 'assets/spa-test.js', 'isEntry' => true],
                    'resources/js/app.js' => ['file' => 'assets/app-test.js', 'isEntry' => true],
                    'resources/css/app.css' => ['file' => 'assets/app-test.css', 'isEntry' => true],
                ]));
            }

            file_put_contents($hotPath, 'http://[::1]:5174');
            Vite::useHotFile($hotPath);

            // Localhost still uses the Vite hot server for HMR.
            $localResponse = $this->get('http://localhost/beranda');
            $localResponse->assertOk();
            $localResponse->assertSee('http://[::1]:5174/resources/js/spa.js', false);

            // Cloudflare Tunnel bypasses loopback hot file and serves built HTTPS assets.
            $tunnelResponse = $this->get('http://demo-share.trycloudflare.com/beranda');
            $tunnelResponse->assertOk();
            $tunnelResponse->assertDontSee('[::1]:5174', false);
            $tunnelResponse->assertSee('https://demo-share.trycloudflare.com/build/assets/', false);

            // Inertia /login route also serves built HTTPS assets cleanly.
            $loginResponse = $this->get('http://demo-share.trycloudflare.com/login');
            $loginResponse->assertOk();
            $loginResponse->assertDontSee('[::1]:5174', false);
            $loginResponse->assertSee('https://demo-share.trycloudflare.com/build/assets/', false);
        } finally {
            if ($hadHot && $originalHot !== null) {
                file_put_contents($hotPath, $originalHot);
            } elseif (is_file($hotPath)) {
                unlink($hotPath);
            }

            if (! $hadManifest && is_file($manifestPath)) {
                unlink($manifestPath);
            }

            Vite::useHotFile($hotPath);
        }
    }
}
