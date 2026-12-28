<?php

use App\Http\Controllers\EventFeedController;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\CalendarOptions;
use Livewire\Livewire;

test('the public calendar is shown with filters', function () {
    $chor = Group::factory()->create(['name' => 'Chor']);
    Group::factory()->create(['name' => 'Sport']);
    Group::factory()->create(['name' => 'Geheim', 'is_public' => false]);
    $location = Location::factory()->create(['name' => 'Gemeindesaal']);
    $event = $chor->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Probe', 'location_raw' => 'Gemeindesaal', 'starts_at' => now()->addDay()]);
    $event->tags()->attach(Tag::create(['name' => 'Offen', 'slug' => 'offen']));

    $this->get('/')
        ->assertOk()
        ->assertSee('calendarView', false)
        ->assertSee(['Chor', 'Sport', 'Gemeindesaal', 'Offen'])
        ->assertDontSee('Geheim');

    expect($event->fresh()->location_id)->toBe($location->id);
});

test('long group and location filters get a search field', function () {
    Group::factory()->count(7)->create();

    $this->get('/')
        ->assertOk()
        ->assertSee('filterList(', false)
        ->assertDontSee('Gruppen filtern');

    Group::factory()->create();

    $this->get('/')
        ->assertSee('Gruppen filtern')
        ->assertDontSee('Orte filtern');
});

test('filters are kept in the url', function () {
    Livewire::withQueryParams(['groups' => ['chor'], 'q' => 'Probe'])
        ->test('pages::calendar')
        ->assertSet('groups', ['chor'])
        ->assertSet('q', 'Probe')
        ->call('resetFilters')
        ->assertSet('groups', [])
        ->assertSet('q', '');
});

test('selected filters are listed and can be removed one by one', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    Group::factory()->create(['name' => 'Sport', 'slug' => 'sport']);

    Livewire::withQueryParams(['groups' => ['chor', 'sport']])
        ->test('pages::calendar')
        ->assertSeeHtml('wire:key="active-groups-chor"')
        ->call('removeFilter', 'groups', 'chor')
        ->assertSet('groups', ['sport'])
        ->assertDontSeeHtml('wire:key="active-groups-chor"')
        ->call('removeFilter', 'q', 'sport')
        ->assertSet('groups', ['sport']);
});

test('the embed view can be framed and is configured from the query', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    Group::factory()->create(['name' => 'Sport', 'slug' => 'sport']);

    $response = $this->get('/embed?groups=chor,sport&view=listMonth&filter=1&theme=dark&header=0')
        ->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee(['Chor', 'Sport']);

    expect($response->getContent())
        ->toContain('listMonth')
        ->toContain('&quot;header&quot;:false');
});

test('invalid embed options fall back to defaults', function () {
    $this->get('/embed?view=<script>&theme=pink')
        ->assertOk()
        ->assertSee('listUpcoming')
        ->assertDontSee('<script>&', false);
});

test('the embed view lists all upcoming events by default', function () {
    config(['calendar.sync_future_days' => 180]);

    $content = $this->get('/embed')->assertOk()->getContent();

    expect($content)
        ->toContain('&quot;view&quot;:&quot;listUpcoming&quot;')
        ->toContain('&quot;upcomingDays&quot;:180');
});

test('the upcoming list never exceeds the largest feed query', function () {
    config(['calendar.sync_future_days' => 1000]);

    expect(CalendarOptions::upcomingDays())->toBe(EventFeedController::MAX_DAYS);
});

test('pages are sent with a content security policy', function () {
    config(['calendar.map_style' => 'https://tiles.example.org/styles/liberty', 'calendar.csp_hosts' => ['https://fonts.example.org']]);

    $policy = $this->get('/')->assertOk()->headers->get('Content-Security-Policy');

    expect($policy)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        ->toContain('connect-src \'self\' https://tiles.example.org https://fonts.example.org')
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]+'/")
        ->not->toContain('unsafe-eval');

    // ohne 'unsafe-eval' nur mit dem CSP-sicheren Alpine von Livewire
    expect(config('livewire.csp_safe'))->toBeTrue();
});

test('the inline scripts carry the nonce of the policy', function () {
    $response = $this->get('/embed?theme=auto')->assertOk();

    preg_match("/'nonce-([A-Za-z0-9]+)'/", (string) $response->headers->get('Content-Security-Policy'), $nonce);

    preg_match_all('/<script\b[^>]*>/', (string) $response->getContent(), $scripts);

    expect($nonce)->toHaveCount(2)
        ->and($scripts[0])->not->toBeEmpty()
        ->each->toContain('nonce="'.$nonce[1].'"');
});

test('only the embed view may be framed by other sites', function () {
    expect($this->get('/embed')->assertOk()->headers->get('Content-Security-Policy'))->toContain('frame-ancestors *')
        ->and($this->get('/')->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'");
});

test('the content security policy can be switched off', function () {
    config(['csp.enabled' => false]);

    $this->get('/')->assertOk()->assertHeaderMissing('Content-Security-Policy');
});

test('security headers are sent', function () {
    $this->get('/')->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security')
        ->assertHeaderMissing('X-Frame-Options');

    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('filter links use arrays the calendar understands', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    Group::factory()->create(['name' => 'Sport', 'slug' => 'sport']);

    expect(CalendarOptions::url(route('home'), ['groups' => ['chor', 'sport'], 'view' => null, 'q' => '']))
        ->toBe(route('home').'?groups[0]=chor&groups[1]=sport');

    $this->get('/?groups[0]=chor')->assertOk()->assertSee('Filter zurücksetzen');
});

test('the embed view accepts arrays and comma separated lists', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    Group::factory()->create(['name' => 'Sport', 'slug' => 'sport']);
    Group::factory()->create(['name' => 'Jugend', 'slug' => 'jugend']);

    foreach (['/embed?groups[0]=chor&groups[1]=sport&filter=1', '/embed?groups[]=chor&groups[]=sport&filter=1', '/embed?groups=chor,sport&filter=1'] as $url) {
        $this->get($url)->assertOk()->assertSee(['Chor', 'Sport'])->assertDontSee('Jugend');
    }
});
