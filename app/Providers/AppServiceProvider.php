<?php

namespace App\Providers;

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
        // Behind a tunnel such as ngrok the page is https but this server only sees http: keep every link and asset on https.
        if (! $this->app->runningInConsole() && strtolower((string) request()->header('X-Forwarded-Proto')) === 'https') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
            request()->server->set('HTTPS', 'on');
        }
    }
}
