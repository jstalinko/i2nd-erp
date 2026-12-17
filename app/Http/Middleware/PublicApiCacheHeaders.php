<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicApiCacheHeaders
{
    public function handle(Request $request, Closure $next, string $profile = 'health'): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $response;
        }

        if ($response->getStatusCode() !== 200) {
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        $ttl = (int) config("public_api.cache_ttl.{$profile}", 0);

        if ($ttl <= 0) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        } else {
            $response->headers->set('Cache-Control', "public, max-age={$ttl}");
        }

        return $response;
    }
}
