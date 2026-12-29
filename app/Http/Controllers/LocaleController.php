<?php

namespace App\Http\Controllers;

use App\Support\Locale;
use Illuminate\Http\RedirectResponse;

/**
 * Sprache wählen und zur vorherigen Seite zurückkehren.
 */
class LocaleController extends Controller
{
    public function __invoke(string $locale): RedirectResponse
    {
        $previous = url()->previous(route('home'));
        $isOwn = parse_url($previous, PHP_URL_HOST) === request()->getHost();

        return redirect()->to($isOwn ? $previous : route('home'))
            ->withCookie(cookie()->forever(Locale::COOKIE, $locale));
    }
}
