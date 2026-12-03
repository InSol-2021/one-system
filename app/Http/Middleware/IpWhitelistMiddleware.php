<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class IpWhitelistMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        // Skip IP whitelist check for admin panel and auth routes
        // This prevents admins from locking themselves out
        $path = $request->path();
        if (str_starts_with($path, 'admin') ||
            str_starts_with($path, 'auth') ||
            str_starts_with($path, 'docs') ||
            str_starts_with($path, 'downloads') ||
            $path === '/' ||
            $path === 'health/database') {
            return $next($request);
        }

        $clientIp = $this->getClientIp($request);

        if (!$this->isIpWhitelisted($clientIp)) {
            \App\Models\AuditLog::record([
                'event_type' => 'security_violation',
                'action' => 'ip_not_whitelisted',
                'description' => "Unauthorized IP access attempt: {$clientIp}",
                'details' => [
                    'endpoint' => $request->path(),
                    'method' => $request->method(),
                ],
                'success' => false,
                'ip_address' => $clientIp,
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'error' => 'Access denied',
                'message' => 'Your IP address is not authorized to access this service',
                'ip' => $clientIp
            ], 403);
        }

        return $next($request);
    }

    /**
     * The client IP as resolved by Laravel's TrustProxies configuration.
     *
     * Forwarding headers (X-Forwarded-For, Client-IP, CF-Connecting-IP, ...)
     * must NOT be read directly: any client can send them, which would let
     * an attacker claim a whitelisted address. Request::ip() only honours
     * them when the request comes through a configured trusted proxy.
     */
    private function getClientIp(Request $request): string
    {
        return (string) $request->ip();
    }

    /**
     * Check if IP is whitelisted.
     * If the whitelist is empty, all IPs are allowed (whitelist is optional).
     * If entries exist, only whitelisted IPs are allowed.
     */
    private function isIpWhitelisted(string $ip): bool
    {
        try {
            $whitelistEntries = DB::table('cas_admin.ip_whitelist')
                ->where('is_active', true)
                ->get();

            // If whitelist is empty, allow all traffic (whitelist is optional)
            if ($whitelistEntries->isEmpty()) {
                return true;
            }

            // Whitelist has entries — enforce it
            foreach ($whitelistEntries as $entry) {
                if ($this->matchesIpRule($ip, $entry->ip_address, $entry->subnet_mask)) {
                    return true;
                }
            }

            return false;

        } catch (\Exception $e) {
            Log::error('IP Whitelist Check Failed', [
                'ip' => $ip,
                'error' => $e->getMessage()
            ]);

            // Fail open — allow traffic if DB check fails (availability > security lockout)
            return true;
        }
    }

    /**
     * Check if IP matches whitelist rule (supports CIDR notation)
     */
    private function matchesIpRule(string $ip, string $whitelistIp, ?string $subnetMask): bool
    {
        if ($ip === $whitelistIp) {
            return true;
        }

        if ($subnetMask) {
            $cidr = $whitelistIp . '/' . $subnetMask;
            return $this->ipInCidr($ip, $cidr);
        }

        return false;
    }

    /**
     * Check if IP is in CIDR range
     */
    private function ipInCidr(string $ip, string $cidr): bool
    {
        list($subnet, $mask) = explode('/', $cidr);

        if (!filter_var($ip, FILTER_VALIDATE_IP) || !filter_var($subnet, FILTER_VALIDATE_IP)) {
            return false;
        }

        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        $maskLong = -1 << (32 - (int)$mask);

        return ($ipLong & $maskLong) === ($subnetLong & $maskLong);
    }
}
