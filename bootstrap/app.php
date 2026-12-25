<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\IpWhitelistMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trusted proxies are set in config/trustedproxy.php. Here, env() does
        // not see the .env file yet.

        // After TrustProxies: only then is a request known to have reached the
        // TLS proxy by HTTPS. Before it, every page would redirect to itself.
        $middleware->append(\App\Http\Middleware\ForceHttps::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\RefuseInvalidText::class);

        // Changing a password signs the user out on every other device, and
        // every session ends some time after the sign-in.
        $middleware->authenticateSessions();

        // Scripts use the JSON endpoints without a CSRF token. Requests from
        // the pages of other sites are recognised by their origin instead.
        $middleware->validateCsrfTokens(except: ['api/*']);
        $middleware->web(append: [\App\Http\Middleware\RefuseForeignOrigins::class]);

        $middleware->alias([
            'auth.session' => \App\Http\Middleware\AuthenticateSession::class,
            'cas.auth' => \App\Http\Middleware\EnsureAuthenticated::class,
            'cas.admin' => \App\Http\Middleware\EnsureAdmin::class,
            'ip.whitelist' => IpWhitelistMiddleware::class,
        ]);

        $middleware->group('api.protected', [
            IpWhitelistMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Laravel gives each error its status, and hides the message of
        // unexpected ones unless APP_DEBUG is on.
        $exceptions->shouldRenderJsonWhen(
            fn (\Illuminate\Http\Request $request) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();
