<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo('2027-03-01 10:00:00');

    $this->chor = Group::factory()->create(['name' => 'Chor', 'slug' => 'chor', 'color' => '#2563eb']);
    $this->sport = Group::factory()->create(['name' => 'Sport', 'slug' => 'sport', 'color' => '#facc15']);
    $this->hidden = Group::factory()->create(['name' => 'Intern', 'slug' => 'intern', 'is_public' => false]);

    $this->saal = Location::factory()->create(['name' => 'Gemeindesaal', 'slug' => 'saal', 'latitude' => 52.5, 'longitude' => 13.4]);

    $this->probe = makeEvent($this->chor, 'Chorprobe', '2027-03-02 19:30', 'Gemeindesaal');
    $this->konzert = makeEvent($this->chor, 'Konzert', '2027-03-20 17:00', 'Stadtkirche', ['Konzert']);
    $this->training = makeEvent($this->sport, 'Training', '2027-03-03 18:00', 'Halle', ['Training']);
    makeEvent($this->hidden, 'Vorstandssitzung', '2027-03-04 18:00');
    makeEvent($this->chor, 'Im April', '2027-04-10 18:00');
});

function makeEvent(Group $group, string $title, string $start, ?string $location = null, array $tags = []): Event
{
    $event = $group->events()->create([
        'uid' => $title,
        'instance_key' => sha1($title),
        'title' => $title,
        'description' => "Beschreibung von {$title}",
        'location_raw' => $location,
        'location_id' => $location ? Location::where('name', $location)->value('id') : null,
        'starts_at' => $start,
        'ends_at' => now()->parse($start)->addHours(2),
    ]);

    foreach ($tags as $name) {
        $event->tags()->attach(Tag::firstOrCreate(['slug' => Tag::slugFor($name)], ['name' => $name]));
    }

    return $event;
}

function feed(array $params = []): TestResponse
{
    return test()->getJson('/events.json?'.http_build_query(array_merge([
        'start' => '2027-03-01T00:00:00+01:00',
        'end' => '2027-04-01T00:00:00+02:00',
    ], $params)));
}

test('the feed returns public events in FullCalendar format', function () {
    $response = feed()->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');

    expect($response->json('*.title'))->toBe(['Chorprobe', 'Training', 'Konzert']);

    $response->assertJsonPath('0.allDay', false)
        ->assertJsonPath('0.backgroundColor', '#2563eb')
        ->assertJsonPath('0.textColor', '#ffffff')
        ->assertJsonPath('0.extendedProps.group.slug', 'chor')
        ->assertJsonPath('0.extendedProps.location.name', 'Gemeindesaal')
        ->assertJsonPath('0.extendedProps.location.lat', 52.5)
        ->assertJsonPath('1.textColor', '#18181b')
        ->assertJsonPath('2.extendedProps.location', null)
        ->assertJsonPath('2.extendedProps.locationRaw', 'Stadtkirche')
        ->assertJsonPath('2.extendedProps.tags.0.name', 'Konzert')
        ->assertJsonPath('0.extendedProps.recurrence', null);
});

test('the feed includes the description of the recurrence', function () {
    Event::where('title', 'Chorprobe')->update(['recurrence' => 'Jede Woche Montag']);

    feed()->assertJsonPath('0.extendedProps.recurrence', 'Jede Woche Montag');
});

test('cancelled events are marked and hidden once they are over', function () {
    Event::whereIn('title', ['Chorprobe', 'Konzert'])->update(['status' => Event::STATUS_CANCELLED]);
    // Ende der Chorprobe ist vorbei, das Konzert steht noch an
    $this->travelTo('2027-03-05 10:00:00');

    $response = feed()->assertOk();

    expect($response->json('*.title'))->toBe(['Training', 'Konzert'])
        ->and($response->json('1.extendedProps.cancelled'))->toBeTrue()
        ->and($response->json('1.classNames'))->toBe(['is-cancelled'])
        ->and($response->json('0.extendedProps.cancelled'))->toBeFalse();
});

test('the feed can be filtered', function (array $params, array $titles) {
    expect(feed($params)->json('*.title'))->toBe($titles);
})->with([
    'by group' => [['groups' => 'sport'], ['Training']],
    'by several groups' => [['groups' => ['chor', 'sport']], ['Chorprobe', 'Training', 'Konzert']],
    'by location' => [['locations' => 'saal'], ['Chorprobe']],
    'by tag' => [['tags' => 'konzert,training'], ['Training', 'Konzert']],
    'by search term' => [['q' => 'kirche'], ['Konzert']],
    'non-public groups are never included' => [['groups' => 'intern'], []],
]);

test('hidden tags are not exposed', function () {
    Tag::where('slug', 'konzert')->update(['is_visible' => false]);

    feed(['groups' => 'chor'])->assertJsonPath('1.extendedProps.tags', []);
});

test('the feed requires a valid range', function () {
    $this->getJson('/events.json')->assertUnprocessable();
    $this->getJson('/events.json?start=2027-03-02&end=2027-03-01')->assertUnprocessable();
});

test('only web links of events are passed on', function () {
    $this->probe->update(['url' => 'https://chor.example.org/probe']);
    $this->training->update(['url' => 'javascript://example.org/%0Aalert(1)']);

    feed()->assertJsonPath('0.extendedProps.link', 'https://chor.example.org/probe')
        ->assertJsonPath('1.extendedProps.link', null);
});

test('the feed is rate limited', function () {
    feed()->assertOk()->assertHeader('X-RateLimit-Limit', '120');
});

test('the feed marks web addresses in descriptions', function () {
    $this->probe->update(['description' => 'Tickets unter: https://example.org/tickets/']);

    $probe = collect(feed()->json())->firstWhere('title', 'Chorprobe');

    expect($probe['extendedProps']['description'])->toBe([
        ['text' => 'Tickets unter: ', 'url' => null],
        ['text' => 'https://example.org/tickets/', 'url' => 'https://example.org/tickets/'],
    ]);
});
