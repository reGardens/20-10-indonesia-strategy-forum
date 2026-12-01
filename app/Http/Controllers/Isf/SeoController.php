<?php

namespace App\Http\Controllers\Isf;

use App\Http\Controllers\Controller;
use App\Services\Isf\IsfSeoService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves environment-aware robots.txt and sitemap.xml for public search engine crawlers.
 */
class SeoController extends Controller
{
    public function robots(Request $request, IsfSeoService $seo): Response
    {
        $response = response($seo->robotsTxt($request), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);

        if (! $seo->isIndexingAllowed($request)) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public function sitemap(Request $request, IsfSeoService $seo): Response
    {
        $publicPath = public_path('sitemap.xml');
        $xml = ($seo->isIndexingAllowed($request) && is_file($publicPath))
            ? (string) file_get_contents($publicPath)
            : $seo->buildSitemap()->render();

        $response = response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);

        if (! $seo->isIndexingAllowed($request)) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
