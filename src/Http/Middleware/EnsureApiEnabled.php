<?php

namespace Milepost\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The routes are always registered, so turning milepost.api.enabled on or off
 * works with a cached route list. While it is off they answer 404.
 */
class EnsureApiEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('milepost.api.enabled'), 404);

        return $next($request);
    }
}
