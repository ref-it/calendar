<?php

use App\Models\Group;
use App\Models\Location;
use App\Services\LocationMatcher;

test('location strings are normalised', function (string $input, string $expected) {
    expect(LocationMatcher::normalize($input))->toBe($expected);
})->with([
    ['  Gemeindesaal, Kirchplatz 1 ', 'gemeindesaal kirchplatz 1'],
    ['Großer Saal', 'grosser saal'],
    ['Halle-Nord / Eingang B', 'halle nord eingang b'],
    ['', ''],
]);

test('events are matched by name and aliases as whole words', function () {
    $saal = Location::factory()->create(['name' => 'Gemeindehaus', 'aliases' => ['Gemeindesaal']]);
    $halle = Location::factory()->create(['name' => 'Halle', 'aliases' => []]);
    $nord = Location::factory()->create(['name' => 'Sporthalle Nord', 'aliases' => ['Halle Nord']]);

    $matcher = new LocationMatcher;

    expect($matcher->match('Gemeindesaal, Kirchplatz 1'))->toBe($saal->id)
        ->and($matcher->match('gemeindehaus'))->toBe($saal->id)
        // Der längste passende Begriff gewinnt
        ->and($matcher->match('Halle Nord, Eingang B'))->toBe($nord->id)
        ->and($matcher->match('Halle'))->toBe($halle->id)
        // Nur ganze Wörter: "Turnhalle" enthält "halle", ist aber ein anderes Wort
        ->and($matcher->match('Turnhalle'))->toBeNull()
        ->and($matcher->match(null))->toBeNull();
});

test('saving a location re-matches existing events', function () {
    $group = Group::factory()->create();
    $event = $group->events()->create([
        'uid' => 'x', 'instance_key' => 'x', 'title' => 'Treffen',
        'location_raw' => 'JuZ, Parkstraße 12', 'starts_at' => now(),
    ]);

    expect($event->fresh()->location_id)->toBeNull();

    $location = Location::factory()->create(['name' => 'Jugendzentrum', 'aliases' => ['JuZ']]);
    expect($event->fresh()->location_id)->toBe($location->id);

    $location->update(['aliases' => []]);
    expect($event->fresh()->location_id)->toBeNull();
});

test('deleting a location releases its events', function () {
    $location = Location::factory()->create(['name' => 'Bibliothek']);
    $event = Group::factory()->create()->events()->create([
        'uid' => 'y', 'instance_key' => 'y', 'title' => 'Lesung',
        'location_raw' => 'Bibliothek', 'starts_at' => now(),
    ]);
    expect($event->fresh()->location_id)->toBe($location->id);

    $location->delete();

    expect($event->fresh()->location_id)->toBeNull();
});

test('aliases are trimmed and de-duplicated', function () {
    $location = Location::factory()->create(['name' => 'Saal', 'aliases' => [' Aula ', 'aula', '', 'Festsaal']]);

    expect($location->fresh()->aliases)->toBe(['Aula', 'Festsaal'])
        ->and($location->slug)->toBe('saal');
});
