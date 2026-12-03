<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceHttps
{
    /**
     * Redirect HTTP to HTTPS and send HSTS when config('app.force_https') is on.
     * Health probes are left on HTTP so container/load-balancer checks work.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https')) {
            return $next($request);
        }

        if (! $request->secure() && ! $request->is('up', 'health', 'health/*')) {
            // 308 preserves the method/body for POSTs.
            return redirect()->secure($request->getRequestUri(), 308);
        }

        $response = $next($request);

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
