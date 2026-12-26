<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Marks the original endpoints as deprecated and points clients at /api/v1. */
class DeprecatedRoute
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Deprecation', 'true');
        $response->headers->set('Link', '</api/v1>; rel="successor-version"');

        return $response;
    }
}
