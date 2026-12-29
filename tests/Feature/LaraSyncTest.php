<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Services\CalDav\CalDavException;
use App\Services\CalendarSync;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->travelTo('2027-01-01 12:00:00');
    $this->group = Group::factory()->create([
        'calendar_type' => 'lara',
        'lara_urls' => ['https://lara.example.org/api/events/keller'],
    ]);
    $this->data = json_decode(file_get_contents(fixture('lara.json')), true);
    Http::fake(['lara.example.org/*' => fn () => Http::response($this->data)]);
});

test('events are imported from Lara', function () {
    $location = Location::factory()->create(['name' => 'bc-Keller', 'aliases' => []]);

    expect(app(CalendarSync::class)->sync($this->group))->toBe(2);

    [$wine, $cancelled] = Event::orderBy('starts_at')->get();

    expect($wine)
        ->title->toBe('Wine & Dine')
        ->description->toBe('Mit Käseplatte')
        ->url->toBe('https://example.org/wine')
        ->location_id->toBe($location->id)
        ->all_day->toBeFalse()
        ->isCancelled()->toBeFalse()
        ->and($wine->starts_at->format('Y-m-d H:i'))->toBe('2027-01-10 20:00')
        ->and($wine->ends_at->format('Y-m-d H:i'))->toBe('2027-01-11 01:00')
        ->and($cancelled)
        ->isCancelled()->toBeTrue()
        ->description->toBeNull();
});

test('changed events keep their ID and missing future events are removed', function () {
    app(CalendarSync::class)->sync($this->group);
    $id = Event::where('title', 'Wine & Dine')->sole()->id;

    $this->data['events'] = [[...$this->data['events'][0], 'name' => 'Wein & Käse', 'start' => '2027-01-09']];
    app(CalendarSync::class)->sync($this->group);

    expect(Event::sole())
        ->id->toBe($id)
        ->title->toBe('Wein & Käse')
        ->starts_at->format('Y-m-d')->toBe('2027-01-09');
});

test('events that are over stay although Lara no longer lists them', function () {
    app(CalendarSync::class)->sync($this->group);

    $this->travelTo('2027-01-11 01:15:00');
    $this->data['events'] = [];
    app(CalendarSync::class)->sync($this->group);

    expect(Event::sole()->title)->toBe('Wine & Dine');
});

test('an entry that became invalid keeps its previous state', function () {
    app(CalendarSync::class)->sync($this->group);

    unset($this->data['events'][0]['start_time']);
    app(CalendarSync::class)->sync($this->group);

    expect(Event::where('title', 'Wine & Dine')->exists())->toBeTrue();
});

test('unusable responses are reported and leave the events untouched', function (mixed $body, int $status, string $message) {
    app(CalendarSync::class)->sync($this->group);

    Http::swap(new Factory);
    Http::fake(['*' => Http::response($body, $status)]);

    expect(fn () => app(CalendarSync::class)->sync($this->group))->toThrow(CalDavException::class, $message)
        ->and(Event::count())->toBe(2)
        ->and($this->group->fresh()->last_sync_error)->toContain($message);
})->with([
    'unknown section' => ['not found', 404, 'Sektion in Lara nicht gefunden'],
    'server error' => ['', 500, 'HTTP 500'],
    'web page' => ['<html></html>', 200, 'keine Veranstaltungen aus Lara'],
]);

test('several addresses are combined', function () {
    $this->group->update(['lara_urls' => [
        'https://lara.example.org/api/events/keller',
        'https://lara.example.org/api/events/bar',
        'https://lara.example.com/api/events/keller',
    ]]);
    // gleiche Installation: dieselbe Veranstaltung; andere Installation: gleiche import_id, andere Veranstaltung
    Http::fake(['lara.example.com/*' => Http::response(['events' => [[...$this->data['events'][0], 'name' => 'Andere Stadt']]])]);

    expect(app(CalendarSync::class)->sync($this->group))->toBe(3)
        ->and(Event::pluck('title')->sort()->values()->all())->toBe(['Andere Stadt', 'Weinabend', 'Wine & Dine']);

    $this->group->update(['lara_urls' => ['https://lara.example.org/api/events/keller']]);
    app(CalendarSync::class)->sync($this->group);

    expect(Event::where('title', 'Andere Stadt')->exists())->toBeFalse();
});

test('if one address fails the others are updated and nothing is removed', function () {
    $this->group->update(['lara_urls' => ['https://lara.example.org/api/events/keller', 'https://lara.example.com/api/events/bar']]);
    $status = 200;
    Http::fake(['lara.example.com/*' => function () use (&$status) {
        return Http::response(['events' => [[...$this->data['events'][1], 'name' => 'Barabend']]], $status);
    }]);
    app(CalendarSync::class)->sync($this->group);

    $status = 404;
    $this->data['events'][0]['name'] = 'Wein & Käse';

    expect(fn () => app(CalendarSync::class)->sync($this->group))
        ->toThrow(CalDavException::class, 'https://lara.example.com/api/events/bar: Sektion in Lara nicht gefunden')
        ->and(Event::pluck('title')->sort()->values()->all())->toBe(['Barabend', 'Wein & Käse', 'Weinabend']);
});
