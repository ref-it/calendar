<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\OidcSession;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class OidcController extends Controller
{
    /**
     * Die Anmeldeseite leitet direkt zum Identity Provider weiter.
     */
    public function redirect(): SymfonyRedirect|Response
    {
        if (blank(config('services.openidconnect.base_url')) || blank(config('services.openidconnect.client_id'))) {
            return $this->fail('OpenID Connect ist nicht eingerichtet. Bitte OIDC_BASE_URL, OIDC_CLIENT_ID und OIDC_CLIENT_SECRET in der .env setzen.', retry: false);
        }

        try {
            return Socialite::driver('openidconnect')->redirect();
        } catch (Throwable $e) {
            Log::error('OIDC-Weiterleitung fehlgeschlagen: '.$e->getMessage());

            return $this->fail('Der Identity Provider ist derzeit nicht erreichbar.');
        }
    }

    public function callback(Request $request): RedirectResponse|Response
    {
        if ($request->filled('error')) {
            return $this->fail((string) $request->input('error_description', $request->input('error')));
        }

        try {
            $identity = Socialite::driver('openidconnect')->user();
        } catch (Throwable $e) {
            Log::warning('OIDC-Anmeldung fehlgeschlagen: '.$e->getMessage());

            return $this->fail('Die Anmeldung konnte nicht abgeschlossen werden.');
        }

        if (! $this->isAllowed($identity)) {
            return $this->fail('Ihr Konto ist nicht für das Admin-Backend freigeschaltet.');
        }

        $user = $this->resolveUser($identity);

        if ($user === null) {
            return $this->fail('Für Ihr Konto ist kein Zugang eingerichtet.');
        }

        // Ohne „Angemeldet bleiben“: Die nächste Anmeldung läuft über das Single
        // Sign-on des IdP ohnehin ohne Eingabe, und eine Abmeldung beim IdP
        // (Back-Channel-Logout) soll nicht durch ein Cookie umgangen werden.
        Auth::login($user);
        $request->session()->regenerate();

        $this->rememberIdpSession($request, $identity, $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Für die Abmeldung: id_token als Hinweis an den IdP (RP-initiated Logout)
     * und die Sitzung beim IdP (sid) für den Back-Channel-Logout.
     */
    private function rememberIdpSession(Request $request, SocialiteUser $identity, User $user): void
    {
        $idToken = data_get($identity, 'accessTokenResponseBody.id_token');

        if (is_string($idToken) && $idToken !== '') {
            $request->session()->put('oidc_id_token', $idToken);
        }

        $raw = method_exists($identity, 'getRaw') ? $identity->getRaw() : [];
        $sid = $raw['sid'] ?? null;

        if (is_string($sid) && $sid !== '') {
            OidcSession::updateOrCreate(
                ['session_id' => $request->session()->getId()],
                ['sid' => $sid, 'user_id' => $user->id],
            );
        }
    }

    private function isAllowed(SocialiteUser $identity): bool
    {
        /** @var list<string> $allowed */
        $allowed = config('calendar.auth.oidc.allowed_groups');

        return $allowed === [] || array_intersect($allowed, $this->groups($identity)) !== [];
    }

    /**
     * @return list<string>
     */
    private function groups(SocialiteUser $identity): array
    {
        $raw = method_exists($identity, 'getRaw') ? $identity->getRaw() : [];
        $groups = data_get($raw, config('calendar.auth.oidc.groups_claim'), []);
        $groups = is_array($groups) ? $groups : explode(',', (string) $groups);

        return array_values(array_unique(array_filter(array_map(fn ($group) => trim((string) $group), $groups), fn ($group) => $group !== '')));
    }

    private function resolveUser(SocialiteUser $identity): ?User
    {
        $sub = (string) $identity->getId();
        $email = $identity->getEmail();
        $name = $identity->getName() ?: $identity->getNickname() ?: $email ?: $sub;

        $user = User::where('oidc_sub', $sub)->first()
            ?? ($email ? User::where('email', $email)->first() : null);

        if ($user === null) {
            if (! config('calendar.auth.oidc.create_users') || blank($email)) {
                return null;
            }

            $user = new User;
        }

        $user->forceFill([
            'oidc_sub' => $sub,
            'name' => $name,
            'email' => $email ?: $user->email,
            'last_login_at' => now(),
            'oidc_groups' => $this->groups($identity),
        ])->save();

        return $user;
    }

    private function fail(string $message, bool $retry = true): Response
    {
        return response()->view('auth.error', ['message' => $message, 'retry' => $retry], 403);
    }
}
