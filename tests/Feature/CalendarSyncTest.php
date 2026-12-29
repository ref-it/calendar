<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Services\CalDav\CalDavClient;
use App\Services\CalDav\CalDavException;
use App\Services\CalendarSync;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo('2027-01-01 12:00:00');
    // Zeitfenster festlegen, damit die Tests nicht von der .env abhängen (CI nutzt .env.example)
    config(['calendar.sync_past_days' => 90, 'calendar.sync_future_days' => 365]);
    $this->group = Group::factory()->withCalendar()->create();
});

function fakeCalDav(string $fixture = 'multistatus.xml'): void
{
    Http::fake(['cloud.example.org/*' => Http::response(file_get_contents(fixture($fixture)), 207)]);
}

test('a REPORT request with time range and credentials is sent', function () {
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    Http::assertSent(function (Request $request) {
        return $request->method() === 'REPORT'
            && $request->url() === 'https://cloud.example.org/remote.php/dav/calendars/user/test/'
            && $request->header('Depth') === ['1']
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('user:secret'))
            && str_contains($request->body(), '<c:time-range start="20261002T220000Z" end="20280101T225959Z"/>');
    });
});

test('recurring events are expanded with exceptions and overrides', function () {
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    $probes = Event::where('uid', 'probe@example.org')->orderBy('starts_at')->get();

    // 4 Vorkommen, davon eines per EXDATE entfernt, eines verschoben
    expect($probes)->toHaveCount(3)
        ->and($probes->pluck('starts_at')->map->format('Y-m-d H:i')->all())
        ->toBe(['2027-01-04 19:30', '2027-01-18 20:00', '2027-01-25 19:30'])
        ->and($probes[1]->title)->toBe('Chorprobe (später)')
        // einzeln abgesagtes Vorkommen bleibt, als abgesagt markiert
        ->and($probes->map->isCancelled()->all())->toBe([false, false, true])
        ->and($probes[0])
        ->description->toBe('Bitte Noten mitbringen.')
        ->location_raw->toBe('Gemeindesaal, Kirchplatz 1')
        ->url->toBe('https://example.org/chor')
        ->all_day->toBeFalse()
        // auch das verschobene Vorkommen gehört zur Serie
        ->and($probes->pluck('recurrence')->unique()->all())->toBe(['Jede Woche Montag'])
        ->and(Event::where('title', 'Einzeltermin')->orWhere('title', 'Chorfreizeit')->pluck('recurrence')->filter()->all())->toBe([]);
});

test('all-day events keep their exclusive end date', function () {
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    $event = Event::where('uid', 'freizeit@example.org')->sole();

    expect($event)
        ->all_day->toBeTrue()
        ->starts_at->format('Y-m-d H:i')->toBe('2027-02-06 00:00')
        ->ends_at->format('Y-m-d H:i')->toBe('2027-02-08 00:00');
});

test('cancelled events are kept and marked, private ones skipped, confidential ones anonymised', function () {
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    expect(Event::where('uid', 'abgesagt@example.org')->sole())
        ->title->toBe('Abgesagt')
        ->isCancelled()->toBeTrue()
        ->and(Event::where('uid', 'privat@example.org')->exists())->toBeFalse();

    $confidential = Event::where('uid', 'vertraulich@example.org')->sole();

    expect($confidential)
        ->title->toBe('Belegt')
        ->description->toBeNull()
        ->location_raw->toBeNull()
        ->and($confidential->tags)->toBeEmpty();
});

test('categories are stored as tags', function () {
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    expect(Tag::orderBy('name')->pluck('name')->all())->toBe(['Ausflug', 'Chor', 'Probe'])
        ->and(Event::where('title', 'Chorprobe')->first()->tags->pluck('slug')->sort()->values()->all())->toBe(['chor', 'probe'])
        ->and(Event::where('title', 'Chorprobe (später)')->first()->tags->pluck('slug')->all())->toBe(['probe']);
});

test('events are matched to locations while syncing', function () {
    $location = Location::factory()->create(['name' => 'Gemeindehaus', 'aliases' => ['Gemeindesaal']]);
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    expect(Event::where('uid', 'probe@example.org')->pluck('location_id')->unique()->all())->toBe([$location->id])
        ->and(Event::where('uid', 'freizeit@example.org')->value('location_id'))->toBeNull();
});

test('re-syncing updates events and removes deleted ones', function () {
    $body = file_get_contents(fixture('multistatus.xml'));
    Http::fake(['cloud.example.org/*' => function () use (&$body) {
        return Http::response($body, 207);
    }]);

    app(CalendarSync::class)->sync($this->group);
    $before = Event::where('title', 'Chorprobe')->first();

    $body = str_replace(
        ['SUMMARY:Chorprobe'."\n", 'UID:freizeit@example.org'],
        ['SUMMARY:Chorprobe neu'."\n", 'UID:freizeit-neu@example.org'],
        $body,
    );

    $count = app(CalendarSync::class)->sync($this->group);

    expect($count)->toBe(6)
        ->and(Event::count())->toBe(6)
        ->and(Event::find($before->id)->title)->toBe('Chorprobe neu')
        ->and(Event::where('uid', 'freizeit@example.org')->exists())->toBeFalse()
        ->and(Event::where('uid', 'freizeit-neu@example.org')->exists())->toBeTrue()
        ->and($this->group->fresh())
        ->last_synced_at->not->toBeNull()
        ->last_sync_error->toBeNull();
});

test('events before the sync window are kept as archive', function () {
    $old = $this->group->events()->create([
        'uid' => 'alt@example.org',
        'instance_key' => sha1('alt'),
        'title' => 'Alter Termin',
        'starts_at' => now()->subYear(),
        'ends_at' => now()->subYear()->addHour(),
    ]);
    fakeCalDav();

    app(CalendarSync::class)->sync($this->group);

    expect(Event::find($old->id))->not->toBeNull();
});

test('plain iCalendar feeds are supported as fallback', function () {
    Http::fake(function (Request $request) {
        return $request->method() === 'REPORT'
            ? Http::response('Method not allowed', 405)
            : Http::response(file_get_contents(fixture('single.ics')), 200, ['Content-Type' => 'text/calendar']);
    });

    app(CalendarSync::class)->sync($this->group);

    expect(Event::sole()->title)->toBe('Einzeltermin');
});

test('authentication errors are reported and stored', function () {
    Http::fake(['*' => Http::response('', 401)]);

    expect(fn () => app(CalendarSync::class)->sync($this->group))
        ->toThrow(CalDavException::class, 'Zugriff verweigert (401)');

    expect($this->group->fresh()->last_sync_error)->toContain('Zugriff verweigert');
});

test('non-calendar responses are rejected', function () {
    Http::fake(function (Request $request) {
        return $request->method() === 'REPORT'
            ? Http::response('', 405)
            : Http::response('<html>Login</html>', 200);
    });

    expect(fn () => app(CalendarSync::class)->sync($this->group))
        ->toThrow(CalDavException::class, 'kein Kalender');
});

test('the sync command synchronises all linked groups', function () {
    Group::factory()->create(); // ohne Kalender
    fakeCalDav();

    $this->artisan('calendar:sync')
        ->expectsOutputToContain('6 Veranstaltungen synchronisiert')
        ->assertSuccessful();
});

test('nextcloud share links are converted to CalDAV urls', function (string $input, string $expected) {
    expect(CalDavClient::normalizeUrl($input))->toBe($expected);
})->with([
    'public link' => ['https://cloud.example.org/apps/calendar/p/AbC123', 'https://cloud.example.org/remote.php/dav/public-calendars/AbC123/'],
    'public link with index.php and view' => ['https://cloud.example.org/index.php/apps/calendar/p/AbC123/dayGridMonth/now', 'https://cloud.example.org/remote.php/dav/public-calendars/AbC123/'],
    'webcal' => ['webcal://cloud.example.org/remote.php/dav/public-calendars/AbC123?export', 'https://cloud.example.org/remote.php/dav/public-calendars/AbC123?export'],
    'caldav url' => ['https://cloud.example.org/remote.php/dav/calendars/user/chor/', 'https://cloud.example.org/remote.php/dav/calendars/user/chor/'],
]);
