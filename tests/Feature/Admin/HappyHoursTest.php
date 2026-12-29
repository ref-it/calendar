<?php

use App\Events\MonitorUpdated;
use App\Models\Event as CalendarEvent;
use App\Models\Group;
use App\Models\HappyHour;
use App\Models\Monitor;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
    $this->travelTo('2027-03-01 12:00:00');
    $this->event = Group::factory()->create()->events()->create([
        'uid' => 'party', 'instance_key' => sha1('party'), 'title' => 'Semesterparty',
        'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-06 03:00',
    ]);
});

function happyHourRow(array $values = []): array
{
    return [...['id' => null, 'drink' => 'Bier', 'price' => '2 €', 'info' => '', 'day' => '2027-03-05', 'from' => '21:00', 'to' => '22:00'], ...$values];
}

test('several happy hours can be added to an event', function () {
    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->assertSee(['Semesterparty', 'aus dem verknüpften Kalender'])
        ->set('tab', 'happy-hours')
        ->call('addHappyHour')
        ->assertSet('happyHours.0.from', '21:00')
        ->assertSet('happyHours.0.to', '22:00')
        ->assertDontSee('happyHours.0.day', false)
        ->set('happyHours.0.drink', 'Cocktails')
        ->set('happyHours.0.price', '4 €')
        ->call('addHappyHour')
        ->assertSet('happyHours.1.from', '22:00')
        ->set('happyHours.1.drink', 'Bier')
        ->set('happyHours.1.price', '2 €')
        ->set('happyHours.1.info', 'nur an der Bar im Keller')
        ->set('happyHours.1.from', '23:30')
        ->set('happyHours.1.to', '00:30')
        ->call('addHappyHour')
        ->set('happyHours.2.drink', 'Sekt')
        ->set('happyHours.2.price', '3 €')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('happyHours.2.drink', 'Sekt');

    expect($this->event->happyHours()->orderBy('starts_at')->get()->map(fn (HappyHour $happyHour) => [
        $happyHour->drink, $happyHour->starts_at->format('Y-m-d H:i'), $happyHour->ends_at->format('Y-m-d H:i'), $happyHour->info,
    ])->all())->toBe([
        ['Cocktails', '2027-03-05 21:00', '2027-03-05 22:00', null],
        ['Bier', '2027-03-05 23:30', '2027-03-06 00:30', 'nur an der Bar im Keller'],
        ['Sekt', '2027-03-06 00:30', '2027-03-06 01:30', null],
    ]);
});

test('a day is chosen for events of several days', function () {
    $this->event->update(['ends_at' => '2027-03-07 03:00']);

    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('tab', 'happy-hours')
        ->call('addHappyHour')
        ->assertSee(['happyHours.0.day', 'Sa, 6. Mär', 'So, 7. Mär'], false)
        ->set('happyHours.0', happyHourRow(['day' => '2027-03-06', 'from' => '20:00', 'to' => '01:00']))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('happyHours.0.day', '2027-03-06');

    expect(HappyHour::sole())
        ->starts_at->format('Y-m-d H:i')->toBe('2027-03-06 20:00')
        ->ends_at->format('Y-m-d H:i')->toBe('2027-03-07 01:00');
});

test('saving keeps the times of unchanged happy hours', function (string $start, string $end) {
    $happyHour = $this->event->happyHours()->create(['drink' => 'Bier', 'price' => '2 €', 'starts_at' => $start, 'ends_at' => $end]);

    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('happyHours.0.price', '1 €')
        ->call('save')
        ->assertHasNoErrors();

    expect($happyHour->fresh())
        ->price->toBe('1 €')
        ->starts_at->format('Y-m-d H:i')->toBe($start)
        ->ends_at->format('Y-m-d H:i')->toBe($end);
})->with([
    'nach Mitternacht' => ['2027-03-06 01:00', '2027-03-06 02:00'],
    'vor einer Verschiebung' => ['2027-02-26 21:00', '2027-02-26 22:00'],
    'länger als ein Tag' => ['2027-03-05 21:00', '2027-03-07 02:00'],
]);

test('happy hours are validated', function () {
    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('happyHours', [happyHourRow(['drink' => '', 'price' => str_repeat('9', 21), 'to' => '21:00'])])
        ->set('tab', 'closing')
        ->call('save')
        ->assertHasErrors(['happyHours.0.drink' => 'required', 'happyHours.0.price' => 'max', 'happyHours.0.to' => 'different'])
        ->assertSet('tab', 'happy-hours');

    expect(HappyHour::count())->toBe(0);
});

test('happy hours can be edited and removed', function () {
    [$beer, $wine] = $this->event->happyHours()->createMany([
        ['drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-05 22:00'],
        ['drink' => 'Wein', 'price' => '3 €', 'starts_at' => '2027-03-05 22:00', 'ends_at' => '2027-03-05 23:00'],
    ])->all();

    $component = Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->assertSet('happyHours.0.drink', 'Bier')
        ->set('happyHours.0.price', '1,50 €')
        ->call('removeHappyHour', 1);

    expect($wine->fresh())->not->toBeNull();

    $component->call('save')->assertHasNoErrors();

    expect($beer->fresh()->price)->toBe('1,50 €')->and($wine->fresh())->toBeNull();
});

test('happy hours of other events cannot be changed', function () {
    $other = $this->event->group->events()->create([
        'uid' => 'other', 'instance_key' => sha1('other'), 'title' => 'Anderes', 'starts_at' => '2027-03-07 20:00',
    ]);
    $foreign = $other->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-07 20:00', 'ends_at' => '2027-03-07 21:00',
    ]);

    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('happyHours', [happyHourRow(['id' => $foreign->id, 'price' => '0 €'])])
        ->call('save')
        ->assertNotFound();

    expect($foreign->fresh()->price)->toBe('2 €');
});

test('changing happy hours updates monitors showing them', function () {
    Monitor::create(['name' => 'Bar', 'slides' => ['events', 'happy_hours']]);
    Monitor::create(['name' => 'Foyer', 'slides' => ['events']]);
    Event::fake([MonitorUpdated::class]);

    $this->event->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-05 22:00',
    ]);

    Event::assertDispatchedTimes(MonitorUpdated::class, 1);
    Event::assertDispatched(MonitorUpdated::class, fn (MonitorUpdated $event) => $event->monitor->name === 'Bar');
});

test('happy hours are removed with their event', function () {
    $this->event->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-05 22:00',
    ]);

    $this->event->delete();

    expect(HappyHour::count())->toBe(0);
});

test('the last round can be announced for events with an end time', function () {
    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('tab', 'closing')
        ->assertSet('lastRound', false)
        ->assertSee('von 02:30 bis 02:45 Uhr')
        ->set('lastRound', true)
        ->call('save');

    expect($this->event->fresh()->last_round)->toBeTrue();

    $allDay = $this->event->group->events()->create([
        'uid' => 'fest', 'instance_key' => sha1('fest'), 'title' => 'Sommerfest', 'starts_at' => '2027-06-01', 'all_day' => true,
    ]);

    Livewire::test('pages::admin.event', ['event' => $allDay->id])
        ->set('tab', 'closing')
        ->assertSee('Nur für Veranstaltungen mit Endzeit möglich.')
        ->set('lastRound', true)
        ->call('save')
        ->assertSet('lastRound', false);

    expect($allDay->fresh()->last_round)->toBeFalse();
});

test('the calendar sync keeps the last round setting', function () {
    $this->event->forceFill(['last_round' => true])->save();

    CalendarEvent::upsert([[
        'group_id' => $this->event->group_id, 'instance_key' => $this->event->instance_key, 'uid' => 'party',
        'title' => 'Semesterparty (neu)', 'starts_at' => '2027-03-05 21:00:00', 'ends_at' => '2027-03-06 04:00:00',
        'all_day' => false, 'created_at' => now(), 'updated_at' => now(),
    ]], ['group_id', 'instance_key'], ['title', 'ends_at', 'updated_at']);

    expect($this->event->fresh())->title->toBe('Semesterparty (neu)')->last_round->toBeTrue();
});

test('the closing can be announced and notifies monitors showing it', function () {
    Monitor::create(['name' => 'Bar', 'slides' => ['closed']]);
    Monitor::create(['name' => 'Foyer', 'slides' => ['events', 'last_round']]);
    Event::fake([MonitorUpdated::class]);

    Livewire::test('pages::admin.event', ['event' => $this->event->id])
        ->set('tab', 'closing')
        ->assertSee('ab 02:45 Uhr „Wir schließen in Kürze“ und bis 03:30 Uhr', false)
        ->set('closing', true)
        ->call('save')
        ->call('save')
        ->assertSet('closing', true);

    expect($this->event->fresh()->closing)->toBeTrue();
    Event::assertDispatchedTimes(MonitorUpdated::class, 1);
    Event::assertDispatched(MonitorUpdated::class, fn (MonitorUpdated $event) => $event->monitor->name === 'Bar');
});

test('the event list links to the edit page and shows the bar settings', function () {
    $this->event->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-05 22:00',
    ]);

    Livewire::test('pages::admin.events')
        ->assertSee(["/admin/events/{$this->event->id}", '1 Happy Hour'], false)
        ->assertDontSee('Letzte Runde');

    $this->get("/admin/events/{$this->event->id}?tab=unbekannt")
        ->assertOk()
        ->assertSee(['<title>Semesterparty', 'aus dem verknüpften Kalender'], false);
});
