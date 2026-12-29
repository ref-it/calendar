<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use Sabre\VObject\Reader;

beforeEach(function () {
    $this->travelTo('2027-03-01 12:00:00');

    Location::factory()->create(['name' => 'Gemeindesaal', 'slug' => 'saal', 'address' => 'Kirchplatz 1', 'latitude' => 52.5, 'longitude' => 13.4]);
    $this->chor = Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    $this->intern = Group::factory()->create(['name' => 'Vorstand', 'slug' => 'vorstand', 'is_public' => false]);

    $this->event = fn (string $title, string $start, ?string $end, array $attributes = [], ?Group $group = null): Event => ($group ?? $this->chor)->events()->create([
        'uid' => $title, 'instance_key' => sha1($title), 'title' => $title, 'starts_at' => $start, 'ends_at' => $end, ...$attributes,
    ]);
    $this->konzert = ($this->event)('Konzert', '2027-03-11 19:30', '2027-03-11 21:30', [
        'description' => "Eintritt frei; Einlass 19 Uhr,\nohne Anmeldung", 'location_raw' => 'Gemeindesaal', 'url' => 'https://konzert.example.org',
    ]);
});

test('the event page shows the event and further events of the group', function () {
    $this->konzert->tags()->attach(Tag::create(['name' => 'Offen', 'slug' => 'offen']));
    ($this->event)('Probe', '2027-03-15 19:30', '2027-03-15 21:00');
    ($this->event)('Sitzung', '2027-03-16 19:30', null, group: $this->intern);

    $this->get("/events/{$this->konzert->id}")
        ->assertOk()
        ->assertSeeInOrder(['Donnerstag', '11', 'Mär 2027', 'Konzert', 'Do, 19:30 bis 21:30 Uhr', 'Gemeindesaal', 'Kirchplatz 1', 'Chor', 'Eintritt frei', 'Offen', 'Weitere Veranstaltungen: Chor', 'Probe'])
        ->assertSee(route('events.ical', $this->konzert), false)
        ->assertSee('https://konzert.example.org')
        ->assertSee('locationMap(52.5, 13.4)', false)
        ->assertDontSee('Sitzung');
});

test('events of non-public groups have no page and no calendar file', function () {
    $event = ($this->event)('Sitzung', '2027-03-16 19:30', null, group: $this->intern);

    foreach (["/events/{$event->id}", "/events/{$event->id}.ics", '/groups/vorstand/calendar.ics', '/events/999999', '/events/abc'] as $url) {
        $this->get($url)->assertNotFound();
    }
});

test('cancelled events are marked on their page', function () {
    $this->konzert->update(['status' => 'CANCELLED']);

    $this->get("/events/{$this->konzert->id}")->assertOk()->assertSeeInOrder(['Konzert', 'Abgesagt']);
});

test('the time label covers all-day, open-ended and multi-day events', function (string $start, ?string $end, bool $allDay, string $label) {
    expect(($this->event)('Termin', $start, $end, ['all_day' => $allDay])->timeLabel())->toBe($label);
})->with([
    ['2027-03-12 00:00', '2027-03-13 00:00', true, 'Fr, ganztägig'],
    ['2027-03-12 00:00', '2027-03-15 00:00', true, 'Fr, 12. bis So, 14. März'],
    ['2027-03-31 00:00', '2027-04-02 00:00', true, 'Mi, 31. März bis Do, 1. April'],
    ['2027-03-12 19:00', null, false, 'Fr, 19:00 Uhr'],
    ['2027-03-12 22:00', '2027-03-13 02:00', false, 'Fr, 22:00 bis 02:00 Uhr'],
    ['2027-03-12 18:00', '2027-03-14 12:00', false, 'Fr, 18:00 Uhr bis So, 14. März, 12:00 Uhr'],
]);

test('the time label can include the date', function () {
    expect($this->konzert->timeLabel(withDate: true))->toBe('Do, 11. März, 19:30 bis 21:30 Uhr');
});

test('an event can be downloaded as calendar file', function () {
    $response = $this->get("/events/{$this->konzert->id}.ics")->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/calendar')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment');

    $calendar = Reader::read((string) $response->getContent());
    expect($calendar->validate())->toBe([])
        ->and((string) $calendar->VEVENT->SUMMARY)->toBe('Konzert')
        ->and((string) $calendar->VEVENT->DTSTART)->toBe('20270311T183000Z')
        ->and((string) $calendar->VEVENT->DTEND)->toBe('20270311T203000Z')
        ->and((string) $calendar->VEVENT->LOCATION)->toBe('Gemeindesaal, Kirchplatz 1')
        ->and((string) $calendar->VEVENT->DESCRIPTION)->toBe("Eintritt frei; Einlass 19 Uhr,\nohne Anmeldung")
        ->and((string) $calendar->VEVENT->URL)->toBe($this->konzert->pageUrl());
});

test('groups and locations can be subscribed to', function () {
    ($this->event)('Freizeit', '2027-03-12 00:00', '2027-03-15 00:00', ['all_day' => true, 'status' => 'CANCELLED']);
    ($this->event)('Alt', '2026-12-01 19:00', '2026-12-01 20:00');
    ($this->event)('Sitzung', '2027-03-16 19:30', null, ['location_raw' => 'Gemeindesaal'], $this->intern);

    $group = Reader::read((string) $this->get('/groups/chor/calendar.ics')->assertOk()->getContent());
    $location = Reader::read((string) $this->get('/locations/saal/calendar.ics')->assertOk()->getContent());
    $titles = fn ($calendar) => array_map(fn ($event) => (string) $event->SUMMARY, $calendar->select('VEVENT'));

    expect($group->validate())->toBe([])
        ->and((string) $group->{'X-WR-CALNAME'})->toBe('Chor')
        ->and($titles($group))->toBe(['Konzert', 'Freizeit'])
        ->and($group->select('VEVENT')[1]->DTSTART->serialize())->toBe("DTSTART;VALUE=DATE:20270312\r\n")
        ->and((string) $group->select('VEVENT')[1]->STATUS)->toBe('CANCELLED')
        ->and($titles($location))->toBe(['Konzert']);
});

test('web addresses in the description are links', function () {
    $this->konzert->update(['description' => 'Tickets <b>unter</b>: https://example.org/tickets/']);

    $this->get("/events/{$this->konzert->id}")
        ->assertOk()
        ->assertSee('Tickets &lt;b&gt;unter&lt;/b&gt;: <a href="https://example.org/tickets/"', false);
});
