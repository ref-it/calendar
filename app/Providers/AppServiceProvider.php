<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Vite;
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
        // Hinter einem Reverse Proxy: echte Besucher-IP (Rate-Limits) und HTTPS erkennen
        /** @var list<string> $proxies */
        $proxies = config('calendar.trusted_proxies');

        if ($proxies !== []) {
            TrustProxies::at($proxies === ['*'] ? '*' : $proxies);
        }

        if (config('csp.enabled')) {
            Vite::useCspNonce(app('csp-nonce'));
        }
    }
}
