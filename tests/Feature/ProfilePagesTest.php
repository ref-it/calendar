<?php

use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\FeedEvent;
use Illuminate\Support\Js;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo('2027-03-01 12:00:00');

    $this->saal = Location::factory()->create([
        'name' => 'Gemeindesaal', 'slug' => 'saal', 'address' => 'Kirchplatz 1',
        'description' => 'Barrierefreier Eingang hinten.', 'url' => 'https://saal.example.org',
        'social_links' => ['instagram' => 'https://www.instagram.com/saal'], 'latitude' => 52.5, 'longitude' => 13.4,
    ]);
    $this->chor = Group::factory()->create([
        'name' => 'Chor', 'slug' => 'chor', 'description' => 'Wir singen jeden Montag.',
        'url' => 'https://chor.example.org', 'social_links' => ['mastodon' => 'https://mastodon.social/@chor'],
    ]);
    $this->intern = Group::factory()->create(['name' => 'Vorstand', 'slug' => 'vorstand', 'is_public' => false]);

    $event = fn (Group $group, string $title, string $start) => $group->events()->create([
        'uid' => $title, 'instance_key' => sha1($title), 'title' => $title,
        'location_raw' => 'Gemeindesaal', 'starts_at' => $start, 'ends_at' => now()->parse($start)->addHours(2),
        'recurrence' => $title === 'Probe' ? 'Jede Woche Montag' : null,
    ]);

    $event($this->chor, 'Vergangen', '2027-02-01 19:00');
    $event($this->chor, 'Probe', '2027-03-08 19:30')->tags()->attach(Tag::create(['name' => 'Offen', 'slug' => 'offen']));
    $event($this->intern, 'Sitzung', '2027-03-09 20:00');
});

test('the group page shows its profile and upcoming events', function () {
    $this->get('/groups/chor')
        ->assertOk()
        ->assertSee(['Chor', 'Wir singen jeden Montag.', 'https://chor.example.org', 'https://mastodon.social/@chor', 'Mastodon'])
        ->assertSeeInOrder(['Montag, 8. März', '19:30', 'Probe', 'Gemeindesaal', 'Offen'])
        ->assertSee(route('locations.show', 'saal'), false)
        ->assertSee(route('home').'?groups[0]=chor', false)
        ->assertDontSee('Vergangen')
        ->assertDontSeeText('Jede Woche Montag');
});

test('the location page shows its profile and upcoming events of public groups', function () {
    $this->get('/locations/saal')
        ->assertOk()
        ->assertSee(['Gemeindesaal', 'Kirchplatz 1', 'Barrierefreier Eingang hinten.', 'Instagram', 'Probe'])
        ->assertSee('locationMap(52.5, 13.4)', false)
        ->assertSee(route('groups.show', 'chor'), false)
        ->assertDontSee('Sitzung');
});

test('pages of non-public groups and unknown entries are not found', function (string $url) {
    $this->get($url)->assertNotFound();
})->with(['/groups/vorstand', '/groups/gibts-nicht', '/locations/gibts-nicht']);

test('the overviews list public groups and all locations', function () {
    $this->get('/groups')->assertOk()->assertSee(['Chor', '1 anstehender Termin'])->assertDontSee('Vorstand');
    $this->get('/locations')->assertOk()->assertSee(['Gemeindesaal', 'Kirchplatz 1', '1 anstehender Termin']);
});

test('profile pages pass the event details to the details modal', function () {
    $this->get('/groups/chor')
        ->assertSee('eventList('.Js::encode([FeedEvent::from($this->chor->events()->where('title', 'Probe')->first())]).')')
        ->assertSee('event-details');
});

test('the location overview shows locations with coordinates on a map', function () {
    Location::factory()->create(['name' => 'Ohne Koordinaten', 'slug' => 'ohne', 'latitude' => null, 'longitude' => null]);

    $points = Js::encode([[
        'name' => 'Gemeindesaal', 'address' => 'Kirchplatz 1', 'page' => route('locations.show', 'saal'),
        'lat' => 52.5, 'lng' => 13.4, 'upcoming' => '1 anstehender Termin',
    ]]);

    $this->get('/locations')->assertOk()->assertSee("locationsMap({$points})");
    $this->get('/groups')->assertOk()->assertDontSee('locationsMap');
});

test('the feed links groups and locations to their pages', function () {
    $this->getJson('/events.json?start=2027-03-01T00:00:00%2B01:00&end=2027-04-01T00:00:00%2B02:00')
        ->assertJsonPath('0.extendedProps.group.page', route('groups.show', 'chor'))
        ->assertJsonPath('0.extendedProps.location.page', route('locations.show', 'saal'));
});

test('logos are deleted together with their group', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/chor.png', 'png');
    $this->chor->update(['logo_path' => 'logos/chor.png']);

    expect($this->chor->logoUrl())->toEndWith('/storage/logos/chor.png');

    $this->chor->delete();

    Storage::disk('public')->assertMissing('logos/chor.png');
});

test('cancelled events are marked on profile pages and not counted', function () {
    $this->chor->events()->create([
        'uid' => 'Konzert', 'instance_key' => sha1('Konzert'), 'title' => 'Konzert', 'status' => 'CANCELLED',
        'starts_at' => '2027-03-12 18:00', 'ends_at' => '2027-03-12 20:00',
    ]);

    $this->get('/groups/chor')->assertSeeInOrder(['Konzert', 'Abgesagt']);
    $this->get('/groups')->assertSee('1 anstehender Termin');
});

test('uploaded logos are served by the app when the web server does not serve them', function () {
    Storage::fake('public')->put('logos/chor.png', 'PNG');
    Storage::fake('local')->put('geheim.txt', 'privat');

    expect($this->get('/storage/logos/chor.png')->assertOk()->streamedContent())->toBe('PNG');

    $this->get('/storage/geheim.txt')->assertNotFound();
    $this->get('/storage/logos/fehlt.png')->assertNotFound();
    $this->get('/storage/..%2F..%2F.env')->assertNotFound();
});
