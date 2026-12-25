<?php

namespace App\Http\Middleware;

use App\Models\ClientSystem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the JSON endpoints under api/ that work with the session cookie.
 *
 * They ask for no CSRF token, because scripts use them too. But a browser says
 * which page a request comes from, and a page cannot change that. So changes
 * requested by the pages of other sites are refused.
 */
class RefuseForeignOrigins
{
    /** Authenticated by the client's own secret, not by a cookie. */
    private const WITH_CLIENT_SECRET = ['api/sso/token', 'api/validate-token'];

    /** These also have to work from the pages of client applications. */
    private const FOR_APPLICATIONS = ['api/login', 'api/register', 'api/logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()
            || ! $request->is('api/*')
            || $request->is(self::WITH_CLIENT_SECRET)
            || $this->isAllowed($request)) {
            return $next($request);
        }

        return response()->json(['error' => 'Requests from other sites are not accepted here.'], 403);
    }

    private function isAllowed(Request $request): bool
    {
        $page = $request->headers->get('Origin') ?? $request->headers->get('Referer');

        if ($page === null) {
            // A script, or a browser that at least tells whether it is this site.
            return in_array($request->headers->get('Sec-Fetch-Site', 'none'), ['none', 'same-origin'], true);
        }

        return $this->host($page) === $request->getHttpHost()
            || ($request->is(self::FOR_APPLICATIONS) && $this->isApplication($page));
    }

    private function isApplication(string $page): bool
    {
        return in_array($this->origin($page), array_map($this->origin(...), [
            ...config('cors.allowed_origins'),
            ...ClientSystem::active()->pluck('callback_url')->filter(),
        ]), true);
    }

    private function origin(string $url): string
    {
        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) . '://' . $this->host($url);
    }

    private function host(string $url): ?string
    {
        $parts = parse_url($url);

        if (! isset($parts['host'])) {
            return null;
        }

        // Browsers leave out the standard ports.
        $standard = ['http' => 80, 'https' => 443][strtolower($parts['scheme'] ?? '')] ?? null;
        $port = $parts['port'] ?? $standard;

        return strtolower($parts['host']) . ($port === $standard ? '' : ":{$port}");
    }
}
