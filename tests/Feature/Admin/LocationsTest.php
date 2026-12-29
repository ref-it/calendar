<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
    $this->group = Group::factory()->create();
});

test('a location with coordinates and aliases can be created', function () {
    $event = $this->group->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Probe', 'location_raw' => 'Gemeindesaal, Kirchplatz 1', 'starts_at' => now()->addDay()]);

    Livewire::test('pages::admin.locations')
        ->call('create')
        ->set('name', 'Gemeindehaus')
        ->set('aliases', "Gemeindesaal\n  \nPfarrsaal")
        ->set('address', 'Kirchplatz 1, Berlin')
        ->set('latitude', 52.519)
        ->set('longitude', 13.401)
        ->call('save')
        ->assertHasNoErrors();

    $location = Location::sole();

    expect($location)
        ->aliases->toBe(['Gemeindesaal', 'Pfarrsaal'])
        ->latitude->toBe(52.519)
        ->longitude->toBe(13.401)
        ->and($event->fresh()->location_id)->toBe($location->id);
});

test('coordinates must be valid and complete', function () {
    Livewire::test('pages::admin.locations')
        ->call('create')
        ->set('name', 'Irgendwo')
        ->set('latitude', 123)
        ->call('save')
        ->assertHasErrors(['latitude' => 'between', 'longitude' => 'required_with']);
});

test('coordinates can be looked up from the address', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
        ['lat' => '52.5162746', 'lon' => '13.3777041', 'display_name' => 'Pariser Platz, Berlin'],
    ])]);

    Livewire::test('pages::admin.locations')
        ->call('create')
        ->set('name', 'Tor')
        ->set('address', 'Pariser Platz, Berlin')
        ->call('geocode')
        ->assertHasNoErrors()
        ->assertSet('latitude', 52.5162746)
        ->assertSet('longitude', 13.3777041);

    Http::assertSent(fn ($request) => $request['q'] === 'Pariser Platz, Berlin' && $request['format'] === 'jsonv2');
});

test('the address search credits OpenStreetMap', function () {
    Livewire::test('pages::admin.locations')
        ->assertSee('Adresssuche über Nominatim')
        ->assertSee('https://www.openstreetmap.org/copyright', false);
});

test('an error is shown when an address cannot be found', function () {
    Http::fake(['*' => Http::response([])]);

    Livewire::test('pages::admin.locations')
        ->call('create')
        ->set('address', 'Nirgendwo 99')
        ->call('geocode')
        ->assertHasErrors('address')
        ->assertSet('latitude', null);
});

test('unmatched location strings can be assigned as alias', function () {
    $location = Location::factory()->create(['name' => 'Jugendzentrum']);
    $event = $this->group->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Treffen', 'location_raw' => 'JuZ Parkstraße', 'starts_at' => now()->addDay()]);

    Livewire::test('pages::admin.locations')
        ->assertSee('JuZ Parkstraße')
        ->call('startAssign', 'JuZ Parkstraße')
        ->set('assignLocationId', $location->id)
        ->call('assign')
        ->assertHasNoErrors();

    expect($location->fresh()->aliases)->toBe(['JuZ Parkstraße'])
        ->and($event->fresh()->location_id)->toBe($location->id);
});

test('a new location can be prefilled from an unmatched string', function () {
    Livewire::test('pages::admin.locations')
        ->call('create', 'Stadtkirche St. Marien, Marktplatz 3, Berlin')
        ->assertSet('name', 'Stadtkirche St. Marien')
        ->assertSet('address', 'Marktplatz 3, Berlin')
        ->assertSet('aliases', 'Stadtkirche St. Marien, Marktplatz 3, Berlin');
});

test('a location can be deleted', function () {
    $location = Location::factory()->create(['name' => 'Saal']);
    $event = $this->group->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'X', 'location_raw' => 'Saal', 'starts_at' => now()]);

    Livewire::test('pages::admin.locations')->call('delete', $location->id);

    expect(Location::count())->toBe(0)
        ->and(Event::find($event->id)->location_id)->toBeNull();
});

test('locations can be searched by alias including umlauts', function () {
    Location::factory()->create(['name' => 'Aula', 'address' => 'Hauptstr. 1', 'aliases' => ['Großer Saal']]);
    Location::factory()->create(['name' => 'Turnhalle', 'address' => 'Hauptstr. 2', 'aliases' => []]);

    expect(DB::table('locations')->where('name', 'Aula')->value('aliases'))->toBe('["Großer Saal"]');

    $component = Livewire::test('pages::admin.locations');

    foreach (['Großer', 'SAAL'] as $term) {
        $component->set('search', $term);
        expect($component->instance()->locations()->pluck('name')->all())->toBe(['Aula']);
    }
});

test('the public profile of a location can be edited', function () {
    Storage::fake('public');
    $location = Location::factory()->create();

    Livewire::test('pages::admin.locations')
        ->call('edit', $location->id)
        ->assertSet('currentLogo', null)
        ->set('social_links.facebook', 'https://www.facebook.com/saal')
        ->set('logo', UploadedFile::fake()->image('saal.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $location->refresh();
    expect($location->social_links)->toBe(['facebook' => 'https://www.facebook.com/saal']);
    Storage::disk('public')->assertExists((string) $location->logo_path);

    Livewire::test('pages::admin.locations')
        ->call('edit', $location->id)
        ->assertSet('currentLogo', $location->logoUrl())
        ->assertSet('social_links.facebook', 'https://www.facebook.com/saal');
});
