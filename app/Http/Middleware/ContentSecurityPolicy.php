<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setzt eine Content Security Policy für HTML-Seiten.
 *
 * Skripte laufen nur vom eigenen Host oder mit der Nonce dieser Anfrage
 * (Vite, Livewire und Flux setzen sie selbst). Ohne 'unsafe-eval': Livewire
 * läuft im CSP-sicheren Modus (config/livewire.php: csp_safe). Inline-Styles
 * brauchen Flux, Livewire und FullCalendar.
 *
 * Mit dem Parameter "embed" (Middleware "csp:embed") darf die Seite auf
 * fremden Websites eingebettet werden, alle anderen Seiten gar nicht.
 */
class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next, string $mode = 'default'): Response
    {
        if (! config('calendar.csp.enabled')) {
            return $next($request);
        }

        // Bei verschachteltem Aufruf (csp:embed auf der Route) dieselbe Nonce verwenden
        $nonce = Vite::cspNonce() ?? Vite::useCspNonce();

        $response = $next($request);

        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || $response->headers->has('Content-Security-Policy')
            // Laravels Fehlerseite im Debug-Modus arbeitet mit Inline-Skripten
            || (config('app.debug') && ($response->exception ?? null) !== null)) {
            return $response;
        }

        $response->headers->set('Content-Security-Policy', $this->policy($nonce, $mode === 'embed'));

        return $response;
    }

    private function policy(string $nonce, bool $embeddable): string
    {
        $external = $this->externalHosts();
        $dev = $this->viteDevServer();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$dev],
            'style-src' => ["'self'", "'unsafe-inline'", ...$dev],
            'img-src' => ["'self'", 'data:', 'blob:', ...$external],
            'font-src' => ["'self'", 'data:', ...$external],
            'connect-src' => ["'self'", ...$external, ...$dev, ...array_map(fn ($url) => preg_replace('#^http#', 'ws', $url), $dev)],
            'worker-src' => ["'self'", 'blob:'],
            'frame-src' => ["'self'"],
            'frame-ancestors' => $embeddable ? ['*'] : ["'none'"],
            'form-action' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_unique($sources)))
            ->implode('; ');
    }

    /** @return list<string> Kartenstil und zusätzlich erlaubte Hosts */
    private function externalHosts(): array
    {
        /** @var list<string> $hosts */
        $hosts = config('calendar.csp.hosts', []);

        return array_values(array_filter([
            $this->origin((string) config('calendar.map_style')),
            ...array_map(fn (string $host) => $this->origin($host), $hosts),
        ]));
    }

    /** @return list<string> Vite-Entwicklungsserver während `npm run dev` */
    private function viteDevServer(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }

        $origin = $this->origin(trim((string) file_get_contents(public_path('hot'))));

        return $origin ? [$origin] : [];
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
