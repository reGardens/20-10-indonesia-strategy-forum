<?php

namespace App\Http\Middleware;

use App\Services\Isf\IsfSeoService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds X-Robots-Tag: noindex, nofollow to every web response when not running
 * on a production domain so staging/local previews cannot be indexed by Google.
 */
class AddNonProductionNoIndexHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! app(IsfSeoService::class)->isIndexingAllowed($request)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
