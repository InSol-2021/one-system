<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
    }
}
