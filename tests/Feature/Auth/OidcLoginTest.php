<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    config([
        'services.openidconnect.base_url' => 'https://id.example.org',
        'services.openidconnect.client_id' => 'calendar',
        'services.openidconnect.client_secret' => 'secret',
    ]);
});

function fakeIdentity(array $raw = []): void
{
    $identity = (new SocialiteUser)->setRaw(array_merge([
        'sub' => 'abc-123',
        'email' => 'anna@example.org',
        'name' => 'Anna Admin',
    ], $raw))->map([
        'id' => $raw['sub'] ?? 'abc-123',
        'email' => array_key_exists('email', $raw) ? $raw['email'] : 'anna@example.org',
        'name' => $raw['name'] ?? 'Anna Admin',
    ]);

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('openidconnect')->andReturn($driver);
}

test('guests are sent to the identity provider', function () {
    $driver = Mockery::mock();
    $driver->shouldReceive('redirect')->andReturn(redirect('https://id.example.org/authorize'));
    Socialite::shouldReceive('driver')->with('openidconnect')->andReturn($driver);

    $this->get('/admin')->assertRedirect('/login');
    $this->get('/login')->assertRedirect('https://id.example.org/authorize');
});

test('an error page is shown when OIDC is not configured', function () {
    config(['services.openidconnect.base_url' => null]);

    $this->get('/login')
        ->assertForbidden()
        ->assertSee('OpenID Connect ist nicht eingerichtet');
});

test('a new user is created on first login', function () {
    fakeIdentity();

    $this->get('/auth/oidc/callback?code=x&state=y')->assertRedirect('/admin');

    $user = User::sole();
    expect($user)
        ->oidc_sub->toBe('abc-123')
        ->email->toBe('anna@example.org')
        ->name->toBe('Anna Admin')
        ->last_login_at->not->toBeNull();

    $this->assertAuthenticatedAs($user);
});

test('an existing user is matched by subject and updated', function () {
    $user = User::factory()->create(['oidc_sub' => 'abc-123', 'name' => 'Alt', 'email' => 'alt@example.org']);
    fakeIdentity();

    $this->get('/auth/oidc/callback?code=x&state=y')->assertRedirect('/admin');

    expect($user->fresh())->name->toBe('Anna Admin')->email->toBe('anna@example.org');
    expect(User::count())->toBe(1);
});

test('login can be restricted to groups', function () {
    config(['calendar.auth.oidc.allowed_groups' => ['kalender-admins']]);

    fakeIdentity(['groups' => ['andere']]);
    $this->get('/auth/oidc/callback?code=x&state=y')
        ->assertForbidden()
        ->assertSee('nicht für das Admin-Backend freigeschaltet');
    $this->assertGuest();
});

test('members of an allowed group may log in', function () {
    config(['calendar.auth.oidc.allowed_groups' => ['kalender-admins']]);

    fakeIdentity(['groups' => ['kalender-admins']]);
    $this->get('/auth/oidc/callback?code=x&state=y')->assertRedirect('/admin');
    $this->assertAuthenticated();
});

test('unknown users are rejected when user creation is disabled', function () {
    config(['calendar.auth.oidc.create_users' => false]);
    fakeIdentity();

    $this->get('/auth/oidc/callback?code=x&state=y')->assertForbidden();
    expect(User::count())->toBe(0);
});

test('errors from the identity provider are shown', function () {
    $this->get('/auth/oidc/callback?error=access_denied&error_description=Abgelehnt')
        ->assertForbidden()
        ->assertSee('Abgelehnt');
});

test('no remember-me cookie is set at login', function () {
    fakeIdentity();

    $response = $this->get('/auth/oidc/callback?code=x&state=y')->assertRedirect('/admin');

    expect(collect($response->headers->getCookies())->map->getName())
        ->not->toContain(Auth::guard('web')->getRecallerName());
});

test('the groups of the user are updated at every login', function () {
    $user = User::factory()->create(['oidc_sub' => 'abc-123', 'oidc_groups' => ['alt']]);
    fakeIdentity(['groups' => ['bar', ' technik ', 'bar']]);

    $this->get('/auth/oidc/callback')->assertRedirect(route('dashboard', absolute: false));

    expect($user->fresh()->oidc_groups)->toBe(['bar', 'technik']);
});
