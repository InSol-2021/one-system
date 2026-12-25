<?php

namespace App\Http\Middleware;

use App\Services\RecaptchaVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Tells browsers what the pages of this site need, so that they refuse
 * everything else, for example a script that somebody managed to inject.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Every inline script must carry this value: nonce="{{ Vite::cspNonce() }}".
        // Livewire and @vite add it to their own.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=(), usb=()',
        ]);

        // The Vite development server and Laravel's debug page need scripts of their own.
        $isDebugPage = config('app.debug') && isset($response->exception)
            && ! $response->exception instanceof HttpExceptionInterface;

        if (! Vite::isRunningHot() && ! $isDebugPage) {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        // Otherwise the pages stay readable on a shared computer after signing out.
        if (Auth::hasUser()) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $recaptcha = app(RecaptchaVerifier::class)->enabled()
            ? ' ' . rtrim(config('recaptchav3.origin'), '/') . '/ https://www.gstatic.com/recaptcha/ https://recaptcha.google.com/recaptcha/'
            : '';

        return implode('; ', [
            "default-src 'self'",
            // unsafe-eval: Alpine, a part of Livewire, evaluates the expressions in the pages.
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$recaptcha}",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "connect-src 'self'{$recaptcha}",
            "frame-src 'self'{$recaptcha}",
            "object-src 'none'",
            "base-uri 'none'",
            // No form-action: Chrome would also block the redirect to a client
            // system that follows a sign-in.
            "frame-ancestors 'self'",
        ]);
    }
}
