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

test('several happy hours can be added to an event', function () {
    $component = Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->assertSet('starts_at', '2027-03-05T21:00')
        ->assertSet('ends_at', '2027-03-05T22:00')
        ->set('drink', 'Cocktails')
        ->set('price', '4 €')
        ->call('saveHappyHour')
        ->assertHasNoErrors()
        ->set('drink', 'Bier')
        ->set('price', '2 €')
        ->set('info', 'nur an der Bar im Keller')
        ->set('starts_at', '2027-03-06T01:00')
        ->set('ends_at', '2027-03-06T02:00')
        ->call('saveHappyHour')
        ->assertHasNoErrors()
        ->assertSee('Cocktails · 4 €')
        ->assertSee('nur an der Bar im Keller');

    expect($this->event->happyHours()->orderBy('starts_at')->pluck('drink')->all())->toBe(['Cocktails', 'Bier']);

    $component->assertSet('drink', '')->assertSet('starts_at', '2027-03-05T21:00');
});

test('happy hours are validated', function () {
    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->set('drink', '')
        ->set('price', str_repeat('9', 21))
        ->set('ends_at', '2027-03-05T20:00')
        ->call('saveHappyHour')
        ->assertHasErrors(['drink' => 'required', 'price' => 'max', 'ends_at' => 'after']);

    expect(HappyHour::count())->toBe(0);
});

test('happy hours can be edited and deleted after confirmation', function () {
    $happyHour = $this->event->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-05 21:00', 'ends_at' => '2027-03-05 22:00',
    ]);

    $component = Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->call('editHappyHour', $happyHour->id)
        ->assertSet('drink', 'Bier')
        ->set('price', '1,50 €')
        ->call('saveHappyHour')
        ->assertHasNoErrors();

    expect($happyHour->fresh()->price)->toBe('1,50 €');

    $component->call('deleteHappyHour', $happyHour->id)->assertSee('Wirklich löschen');
    expect($happyHour->fresh())->not->toBeNull();

    $component->call('deleteHappyHour', $happyHour->id);
    expect($happyHour->fresh())->toBeNull();
});

test('happy hours of other events cannot be changed', function () {
    $other = $this->event->group->events()->create([
        'uid' => 'other', 'instance_key' => sha1('other'), 'title' => 'Anderes', 'starts_at' => '2027-03-07 20:00',
    ]);
    $foreign = $other->happyHours()->create([
        'drink' => 'Bier', 'price' => '2 €', 'starts_at' => '2027-03-07 20:00', 'ends_at' => '2027-03-07 21:00',
    ]);

    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->call('deleteHappyHour', $foreign->id)
        ->call('deleteHappyHour', $foreign->id)
        ->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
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
    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->assertSet('lastRound', false)
        ->assertSee('von 02:30 bis 02:45 Uhr')
        ->set('lastRound', true);

    expect($this->event->fresh()->last_round)->toBeTrue();

    $allDay = $this->event->group->events()->create([
        'uid' => 'fest', 'instance_key' => sha1('fest'), 'title' => 'Sommerfest', 'starts_at' => '2027-06-01', 'all_day' => true,
    ]);

    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $allDay->id)
        ->assertSee('Nur für Veranstaltungen mit Endzeit möglich.')
        ->set('lastRound', true)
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

    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $this->event->id)
        ->assertSee('ab 02:45 Uhr „Wir schließen in Kürze“ und bis 03:30 Uhr', false)
        ->set('closing', true)
        ->assertSet('closing', true);

    expect($this->event->fresh()->closing)->toBeTrue();
    Event::assertDispatchedTimes(MonitorUpdated::class, 1);
    Event::assertDispatched(MonitorUpdated::class, fn (MonitorUpdated $event) => $event->monitor->name === 'Bar');
});
