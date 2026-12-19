<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\OidcSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\OpenIDConnect\Provider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * Abmelden: beendet die Sitzung hier und, falls der IdP es unterstützt, auch
 * beim Identity Provider (RP-initiated Logout). Von dort geht es über
 * auth/oidc/logged-out zurück zum öffentlichen Kalender (die Adresse muss beim
 * IdP als Post-Logout-Adresse erlaubt sein).
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $idToken = $request->session()->get('oidc_id_token');

        OidcSession::where('session_id', $request->session()->getId())->delete();

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        try {
            /** @var Provider $provider */
            $provider = Socialite::driver('openidconnect');

            return $provider->logout(is_string($idToken) ? $idToken : null, route('oidc.logged-out'));
        } catch (Throwable $e) {
            // kein end_session_endpoint oder IdP nicht erreichbar: nur hier abgemeldet
            Log::info('Abmeldung beim Identity Provider nicht möglich: '.$e->getMessage());

            return redirect()->route('home');
        }
    }

    /**
     * Rücksprung vom IdP: den State der Abmeldung einlösen (er gilt nur einmal)
     * und ohne Parameter in der Adresse zum öffentlichen Kalender.
     */
    public function loggedOut(Request $request): RedirectResponse
    {
        /** @var Provider $provider */
        $provider = Socialite::driver('openidconnect');
        $provider->validateLogoutState($request);

        return redirect()->route('home');
    }
}
