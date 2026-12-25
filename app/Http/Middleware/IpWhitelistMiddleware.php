<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\IpWhitelist;
use App\Support\Sender;
use Closure;
use Illuminate\Http\Request;

class IpWhitelistMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        // As resolved by TrustProxies. Headers such as X-Forwarded-For must not
        // be read directly: any client can send them. When the list cannot be
        // read, the error ends the request: nobody gets in unchecked.
        $ip = (string) $request->ip();

        if (IpWhitelist::check($ip)['allowed']) {
            return $next($request);
        }

        AuditLog::recordOnce('ip not whitelisted ' . Sender::network($request), [
            'event_type' => 'security_violation',
            'action' => 'ip_not_whitelisted',
            'description' => "Unauthorized IP access attempt: {$ip}",
            'details' => [
                'endpoint' => $request->path(),
                'method' => $request->method(),
            ],
            'success' => false,
        ]);

        return response()->json([
            'error' => 'Access denied',
            'message' => 'Your IP address is not authorized to access this service',
            'ip' => $ip,
        ], 403);
    }
}
