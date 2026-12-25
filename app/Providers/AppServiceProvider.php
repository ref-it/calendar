<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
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

        Gate::define('admin', fn (User $user) => $user->isAdmin());

        if (config('csp.enabled')) {
            Vite::useCspNonce(app('csp-nonce'));
        }
    }
}
