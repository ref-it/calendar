<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprache der Seite: die gewählte (Cookie), sonst die des Browsers. Einbettungen
 * richten sich nach dem Parameter lang, weil sie zur umgebenden Website passen sollen.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->locale($request));

        return $next($request);
    }

    private function locale(Request $request): string
    {
        if ($request->routeIs('embed')) {
            $lang = $request->query('lang');

            return is_string($lang) && Locale::isSupported($lang) ? $lang : Locale::DEFAULT;
        }

        $chosen = $request->cookie(Locale::COOKIE);

        return is_string($chosen) && Locale::isSupported($chosen)
            ? $chosen
            : (string) $request->getPreferredLanguage(array_keys(Locale::NAMES));
    }
}
