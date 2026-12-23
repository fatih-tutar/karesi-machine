<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventSearchIndexing
{
    /**
     * Public marketing routes that may be indexed. Everything else gets noindex.
     *
     * @var list<string>
     */
    private const INDEXABLE_ROUTE_NAMES = [
        'home',
        'public.trial',
        'public.references',
        'public.contact',
        'public.robots',
        'public.sitemap',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $request->routeIs(...self::INDEXABLE_ROUTE_NAMES)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
