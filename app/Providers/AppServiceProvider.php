<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAuthenticated;
use App\Support\Sender;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Generate https:// URLs (forms, redirects, assets) once TLS is in
        // front of the app. Plain HTTP requests are redirected by
        // ForceHttps middleware.
        if (config('app.force_https')) {
            URL::forceScheme('https');
        }

        // Every way to be signed in (session, "remember me") goes through this
        // provider, so a deactivated account is signed out everywhere at once.
        Auth::provider('active-users', fn ($app, array $config) => (new EloquentUserProvider(
            $app['hash'],
            $config['model']
        ))->withQuery(fn ($query) => $query->where('is_active', true)));

        // Forms that everybody can send. Each has a limit of its own.
        foreach (['register' => [5, 10], 'forgot-password' => [5, 1], 'reset-password' => [10, 1]] as $form => [$times, $minutes]) {
            RateLimiter::for($form, fn (Request $request) => Limit::perMinutes($minutes, $times)->by(Sender::network($request)));
        }

        // Livewire repeats these checks on every later request of a page, not
        // only when the page loads.
        Livewire::addPersistentMiddleware([EnsureAuthenticated::class, EnsureAdmin::class]);
    }
}
