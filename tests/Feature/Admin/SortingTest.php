<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
    $this->travelTo('2027-03-01 12:00:00');
});

function sortEvent(Group $group, string $title, string $start, ?Location $location = null): Event
{
    return $group->events()->create([
        'uid' => $title, 'instance_key' => sha1($title), 'title' => $title,
        'location_id' => $location?->id, 'location_raw' => $location?->name,
        'starts_at' => $start, 'ends_at' => now()->parse($start)->addHour(),
    ]);
}

test('events can be sorted by column and direction', function () {
    $chor = Group::factory()->create(['name' => 'Chor']);
    $sport = Group::factory()->create(['name' => 'Sport']);
    $halle = Location::factory()->create(['name' => 'Halle']);
    $saal = Location::factory()->create(['name' => 'Saal']);
    sortEvent($sport, 'Training', '2027-03-02 18:00', $halle);
    sortEvent($chor, 'Probe', '2027-03-03 19:00', $saal);
    sortEvent($chor, 'Konzert', '2027-03-04 17:00', $halle);

    $titles = fn ($component) => $component->instance()->events->pluck('title')->all();

    $component = Livewire::test('pages::admin.events');
    expect($titles($component))->toBe(['Training', 'Probe', 'Konzert']);

    $component->call('sort', 'title');
    expect($titles($component))->toBe(['Konzert', 'Probe', 'Training'])
        ->and($component->get('sortDirection'))->toBe('asc');

    $component->call('sort', 'title');
    expect($titles($component))->toBe(['Training', 'Probe', 'Konzert']);

    $component->call('sort', 'group');
    expect($titles($component))->toBe(['Probe', 'Konzert', 'Training']);

    $component->call('sort', 'location');
    expect($titles($component)[2])->toBe('Probe');

    // unbekannte Spalten werden ignoriert
    $component->call('sort', 'description');
    expect($component->get('sortBy'))->toBe('location');
});

test('groups, locations and tags can be sorted', function () {
    Group::factory()->create(['name' => 'B', 'sort_order' => 1]);
    Group::factory()->create(['name' => 'A', 'sort_order' => 2]);
    Location::factory()->create(['name' => 'Ohne Karte']);
    Location::factory()->create(['name' => 'Mit Karte', 'latitude' => 52.5, 'longitude' => 13.4]);
    Tag::create(['name' => 'Zeta', 'slug' => 'a-zeta']);
    Tag::create(['name' => 'Alpha', 'slug' => 'z-alpha']);

    $groups = Livewire::test('pages::admin.groups');
    expect($groups->instance()->groups->pluck('name')->all())->toBe(['B', 'A']);
    $groups->call('sort', 'name');
    expect($groups->instance()->groups->pluck('name')->all())->toBe(['A', 'B']);

    $locations = Livewire::test('pages::admin.locations')->call('sort', 'map');
    expect($locations->instance()->locations->pluck('name')->all())->toBe(['Mit Karte', 'Ohne Karte']);

    $tags = Livewire::test('pages::admin.tags')->call('sort', 'slug');
    expect($tags->instance()->tags->pluck('name')->all())->toBe(['Zeta', 'Alpha']);
});

test('the sort order is kept in the url', function () {
    Livewire::withQueryParams(['sort' => 'title', 'dir' => 'desc'])
        ->test('pages::admin.events')
        ->assertSet('sortBy', 'title')
        ->assertSet('sortDirection', 'desc');
});
