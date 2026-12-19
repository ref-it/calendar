<?php

use App\Models\OidcSession;
use App\Models\User;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;
use SocialiteProviders\Manager\OAuth2\User as SocialiteUser;

beforeEach(function () {
    config([
        'services.openidconnect.base_url' => 'https://id.example.org',
        'services.openidconnect.client_id' => 'calendar',
        'services.openidconnect.client_secret' => 'secret',
    ]);
});

function oidcDriver(): MockInterface
{
    $driver = Mockery::mock();
    Socialite::shouldReceive('driver')->with('openidconnect')->andReturn($driver);

    return $driver;
}

function idpSession(User $user, string $sid, string $sessionId): OidcSession
{
    return OidcSession::create(['sid' => $sid, 'session_id' => $sessionId, 'user_id' => $user->id]);
}

test('the session at the identity provider is remembered at login', function () {
    $identity = (new SocialiteUser)
        ->setRaw(['sub' => 'abc-123', 'email' => 'anna@example.org', 'name' => 'Anna', 'sid' => 'idp-session-1'])
        ->map(['id' => 'abc-123', 'email' => 'anna@example.org', 'name' => 'Anna'])
        ->setAccessTokenResponseBody(['id_token' => 'the.id.token']);
    oidcDriver()->shouldReceive('user')->andReturn($identity);

    $this->get('/auth/oidc/callback?code=x&state=y')->assertRedirect('/admin');

    expect(OidcSession::sole())
        ->sid->toBe('idp-session-1')
        ->session_id->toBe(session()->getId())
        ->user_id->toBe(User::sole()->id)
        ->and(session('oidc_id_token'))->toBe('the.id.token');
});

test('logging out also ends the session at the identity provider', function () {
    $user = actingAsAdmin();
    $sessionId = Str::random(40);
    idpSession($user, 'idp-session-1', $sessionId);
    idpSession($user, 'idp-session-2', Str::random(40));

    oidcDriver()->shouldReceive('logout')
        ->with('the.id.token', route('oidc.logged-out'))
        ->andReturn(redirect('https://id.example.org/logout?id_token_hint=the.id.token'));

    $this->withCookie(config('session.cookie'), $sessionId)
        ->withSession(['oidc_id_token' => 'the.id.token'])
        ->post('/logout')
        ->assertRedirect('https://id.example.org/logout?id_token_hint=the.id.token');

    $this->assertGuest();
    expect(OidcSession::pluck('sid')->all())->toBe(['idp-session-2']);
});

test('logging out works without logout support at the identity provider', function () {
    actingAsAdmin();

    oidcDriver()->shouldReceive('logout')->andThrow(new InvalidArgumentException('no end_session_endpoint'));

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

test('the identity provider returns to the calendar after logging out', function () {
    oidcDriver()->shouldReceive('validateLogoutState')->once()->andReturn(true);

    $this->get('/auth/oidc/logged-out?state=abc')->assertRedirect('/');
});

test('a back-channel logout ends the matching session', function () {
    $user = User::factory()->create();
    Session::getHandler()->write('session-a', 'payload-a');
    Session::getHandler()->write('session-b', 'payload-b');
    idpSession($user, 'idp-session-1', 'session-a');
    idpSession($user, 'idp-session-2', 'session-b');

    oidcDriver()->shouldReceive('verifyLogoutToken')->with('the.logout.token')
        ->andReturn(['sid' => 'idp-session-1', 'sub' => 'abc-123']);

    // ohne CSRF-Token: der IdP ruft die Adresse direkt auf
    $this->post('/auth/oidc/backchannel-logout', ['logout_token' => 'the.logout.token'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    expect(Session::getHandler()->read('session-a'))->toBe('')
        ->and(Session::getHandler()->read('session-b'))->toBe('payload-b')
        ->and(OidcSession::pluck('sid')->all())->toBe(['idp-session-2']);
});

test('a back-channel logout without sid ends all sessions of the user', function () {
    $user = User::factory()->create(['oidc_sub' => 'abc-123']);
    $other = User::factory()->create(['oidc_sub' => 'xyz-789']);
    idpSession($user, 'idp-session-1', 'session-a');
    idpSession($user, 'idp-session-2', 'session-b');
    idpSession($other, 'idp-session-3', 'session-c');

    oidcDriver()->shouldReceive('verifyLogoutToken')->andReturn(['sub' => 'abc-123']);

    $this->post('/auth/oidc/backchannel-logout', ['logout_token' => 'the.logout.token'])->assertOk();

    expect(OidcSession::pluck('sid')->all())->toBe(['idp-session-3']);
});

test('invalid logout tokens are rejected', function () {
    oidcDriver()->shouldReceive('verifyLogoutToken')->andThrow(new InvalidArgumentException('Logout token: invalid audience.'));
    $this->post('/auth/oidc/backchannel-logout', ['logout_token' => 'forged'])->assertStatus(400);

    $this->post('/auth/oidc/backchannel-logout')->assertStatus(400);
});

test('entries of expired sessions are pruned', function () {
    $user = User::factory()->create();
    Session::getHandler()->write('active', 'payload');
    idpSession($user, 'idp-1', 'active')->forceFill(['updated_at' => now()->subDays(2)])->save();
    idpSession($user, 'idp-2', 'expired')->forceFill(['updated_at' => now()->subDays(2)])->save();
    idpSession($user, 'idp-3', 'recent');

    expect(OidcSession::prune())->toBe(1)
        ->and(OidcSession::pluck('sid')->sort()->values()->all())->toBe(['idp-1', 'idp-3']);
});
