<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\OidcSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\OpenIDConnect\Provider;

/**
 * OpenID Connect Back-Channel Logout: Der Identity Provider meldet hier, dass
 * eine Sitzung bei ihm beendet wurde (Abmeldung in einer anderen Anwendung,
 * durch einen Administrator usw.). Die zugehörigen Sitzungen werden beendet.
 *
 * Der logout_token wird vollständig geprüft (Signatur, Aussteller, Empfänger,
 * Zeit, Ereignis, Wiederholung). Mit sid endet genau diese Sitzung, nur mit sub
 * alle Sitzungen des Benutzers.
 */
class BackchannelLogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $token = $request->input('logout_token');

        if (! is_string($token) || $token === '') {
            return $this->respond(400);
        }

        try {
            /** @var Provider $provider */
            $provider = Socialite::driver('openidconnect');
            $claims = $provider->verifyLogoutToken($token);
        } catch (InvalidArgumentException $e) {
            Log::warning('Back-Channel-Logout abgelehnt: '.$e->getMessage());

            return $this->respond(400);
        }

        $sid = isset($claims['sid']) && is_string($claims['sid']) ? $claims['sid'] : null;
        $sub = isset($claims['sub']) && is_string($claims['sub']) ? $claims['sub'] : null;

        $query = OidcSession::query();

        if ($sid !== null) {
            $query->where('sid', $sid);
        } else {
            $query->whereIn('user_id', User::where('oidc_sub', $sub)->select('id'));
        }

        $count = OidcSession::terminate($query);

        Log::info("Back-Channel-Logout: {$count} Sitzung(en) beendet.");

        return $this->respond(200);
    }

    private function respond(int $status): Response
    {
        return response('', $status)->header('Cache-Control', 'no-store');
    }
}
