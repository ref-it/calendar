<?php

use App\Events\MonitorUpdated;
use App\Models\Canteen;
use App\Models\Group;
use App\Models\Monitor;
use App\Models\Slide;
use App\Services\Monitors\CanteenMenu;
use App\Services\Monitors\DwdStations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
});

test('monitors can be created with all content options', function () {
    Http::fake([DwdStations::CATALOG_URL => Http::response(fixtureContents('dwd-stations.cfg'))]);
    $group = Group::factory()->create();
    $canteen = Canteen::create(['name' => 'Mensa Ehrenberg', 'external_id' => 46]);
    Event::fake([MonitorUpdated::class]);

    $component = Livewire::test('pages::admin.monitor')
        ->set('name', 'Foyer')
        ->set('slides', ['events', 'weather', 'canteen'])
        ->set('theme', 'light')
        ->set('group_ids', [(string) $group->id])
        ->set('bar_group_ids', [(string) $group->id])
        ->set('canteen_ids', [(string) $canteen->id])
        ->set('nina_ars', '160700000000')
        ->set('stationSearch', 'ilm');

    expect(array_column($component->instance()->stations, 'id'))->toBe(['N5346']);

    $component->call('selectStation', 'N5346')
        ->assertSet('stationSearch', '')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect('/admin/monitors/'.Monitor::sole()->id.'?tab=settings');

    $monitor = Monitor::sole();
    expect($monitor->token)->toHaveLength(40)
        ->and($monitor->slides)->toBe(['events', 'weather', 'canteen'])
        ->and($monitor->theme)->toBe('light')
        ->and($monitor->group_ids)->toBe([$group->id])
        ->and($monitor->location_ids)->toBeNull()
        ->and($monitor->bar_group_ids)->toBe([$group->id])
        ->and($monitor->bar_location_ids)->toBeNull()
        ->and($monitor->dwd_station_id)->toBe('N5346')
        ->and($monitor->canteens->pluck('id')->all())->toBe([$canteen->id]);
    Event::assertDispatchedTimes(MonitorUpdated::class, 1);
});

test('monitor settings are validated', function () {
    Livewire::test('pages::admin.monitor')
        ->set('slides', [])
        ->set('nina_ars', '1607')
        ->set('slide_duration', 1)
        ->call('save')
        ->assertHasErrors(['name', 'slides', 'nina_ars', 'slide_duration'])
        ->assertSet('tab', 'settings')
        ->set('tab', 'weather')
        ->call('save')
        ->assertSet('tab', 'weather')
        ->set(['name' => 'Foyer', 'slide_duration' => 10, 'nina_ars' => ''])
        ->call('save')
        ->assertHasErrors(['slides'])
        ->assertSet('tab', 'contents');

    expect(Monitor::count())->toBe(0);
});

test('contents can be put in any order', function () {
    $monitor = Monitor::create(['name' => 'Foyer', 'slides' => ['media', 'events']]);
    $component = Livewire::test('pages::admin.monitor', ['monitor' => $monitor->id]);

    expect(array_slice($component->get('slideOrder'), 0, 3))->toBe(['media', 'events', 'last_round'])
        ->and($component->get('slideOrder'))->toHaveCount(count(Monitor::SLIDES));

    $component->set('slides', ['media', 'events', 'weather', 'happy_hours'])
        ->call('reorderSlide', 'weather', 0)
        ->call('moveSlide', 'events', -1)
        ->call('moveSlide', 'weather', -1)
        ->call('reorderSlide', 'unbekannt', 0)
        ->call('save')
        ->assertHasNoErrors();

    expect($monitor->fresh()->slides)->toBe(['weather', 'events', 'media', 'happy_hours']);
});

test('monitors can be edited, get a new address and be deleted', function () {
    $monitor = Monitor::create(['name' => 'Foyer', 'slides' => ['events'], 'nina_ars' => '160700000000']);
    $token = $monitor->token;

    Livewire::test('pages::admin.monitor', ['monitor' => $monitor->id])
        ->assertSee($monitor->url())
        ->assertSet('name', 'Foyer')
        ->assertSet('nina_ars', '160700000000')
        ->set('name', 'Eingang')
        ->set('nina_ars', '')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::admin.monitors')
        ->assertSee(["/admin/monitors/{$monitor->id}", 'Eingang'], false)
        ->call('regenerate', $monitor->id);

    $monitor->refresh();
    expect($monitor->name)->toBe('Eingang')
        ->and($monitor->nina_ars)->toBeNull()
        ->and($monitor->token)->not->toBe($token);

    Livewire::test('pages::admin.monitors')->call('delete', $monitor->id);
    expect(Monitor::count())->toBe(0);
});

test('image slides are uploaded with their dimensions', function () {
    Storage::fake('public');
    $monitor = Monitor::create(['name' => 'Foyer', 'slides' => ['media']]);

    Livewire::test('pages::admin.slides')
        ->call('create')
        ->set('name', 'Plakat')
        ->set('files', [UploadedFile::fake()->image('quer.png', 1920, 1080), UploadedFile::fake()->image('hoch.png', 1080, 1920)])
        ->set('weekdays', ['1', '5'])
        ->set('start_time', '08:00')
        ->set('end_time', '18:00')
        ->set('monitor_ids', [(string) $monitor->id])
        ->call('save')
        ->assertHasNoErrors();

    $slide = Slide::with('sources')->sole();
    expect($slide->type)->toBe('image')
        ->and($slide->weekdays)->toBe([1, 5])
        ->and($slide->sources->map->ratio()->all())->toBe(['16:9', '9:16'])
        ->and($slide->monitors->pluck('id')->all())->toBe([$monitor->id]);
    Storage::disk('public')->assertExists($slide->sources[0]->path);
});

test('a slide needs files and cannot mix images and videos', function () {
    Storage::fake('public');

    Livewire::test('pages::admin.slides')
        ->call('create')
        ->set('name', 'Leer')
        ->call('save')
        ->assertHasErrors('files')
        ->set('files', [UploadedFile::fake()->image('a.png'), UploadedFile::fake()->create('b.mp4', 100, 'video/mp4')])
        ->call('save')
        ->assertHasErrors('files');

    Livewire::test('pages::admin.slides')
        ->call('create')
        ->set('name', 'Text')
        ->set('files', [UploadedFile::fake()->create('c.pdf', 10, 'application/pdf')])
        ->call('save')
        ->assertHasErrors('files.0');

    expect(Slide::count())->toBe(0);
});

test('deleting a slide removes its files', function () {
    Storage::fake('public');
    Livewire::test('pages::admin.slides')
        ->call('create')
        ->set('name', 'Plakat')
        ->set('files', [UploadedFile::fake()->image('a.png', 800, 600), UploadedFile::fake()->image('b.png', 600, 800)])
        ->call('save');
    $slide = Slide::with('sources')->sole();
    [$first, $second] = $slide->sources;

    Livewire::test('pages::admin.slides')
        ->call('edit', $slide->id)
        ->call('removeSource', $first->id)
        ->call('removeSource', $second->id)
        ->assertHasErrors('files');

    Storage::disk('public')->assertMissing($first->path);
    Storage::disk('public')->assertExists($second->path);

    Livewire::test('pages::admin.slides')->call('delete', $slide->id);
    Storage::disk('public')->assertMissing($second->path);
    expect(Slide::count())->toBe(0);
});

test('canteens can be managed and fetched on demand', function () {
    Http::fake([CanteenMenu::URL => Http::response(fixtureContents('stw-menu.html'))]);

    Livewire::test('pages::admin.canteens')
        ->call('create')
        ->set('name', 'Mensa Ehrenberg')
        ->set('external_id', '46')
        ->call('save')
        ->assertHasNoErrors();

    $canteen = Canteen::sole();
    Livewire::test('pages::admin.canteens')->call('fetch', $canteen->id);
    expect($canteen->fresh()->todaysMenu()[0]['meals'])->toHaveCount(4);

    Livewire::test('pages::admin.canteens')
        ->call('edit', $canteen->id)
        ->set('external_id', '47')
        ->call('save');
    expect($canteen->fresh()->menu)->toBeNull();

    Livewire::test('pages::admin.canteens')->call('delete', $canteen->id);
    expect(Canteen::count())->toBe(0);
});

test('closed messages are prefilled and stored one per line', function () {
    Event::fake([MonitorUpdated::class]);

    Livewire::test('pages::admin.monitor')
        ->assertSet('closed_messages', implode("\n", Monitor::defaultClosedMessages('de')))
        ->set('name', 'Bar')
        ->set('slides', ['closed'])
        ->set('closed_messages', " Gute Nacht! \n\nKommt gut heim.\n")
        ->call('save')
        ->assertHasNoErrors();

    expect(Monitor::sole()->closedMessages())->toBe(['Gute Nacht!', 'Kommt gut heim.']);

    Monitor::sole()->update(['closed_messages' => null]);
    expect(Monitor::sole()->closedMessages())->toBe(Monitor::defaultClosedMessages('de'));
});

test('switching the language replaces untouched default messages', function () {
    Event::fake([MonitorUpdated::class]);

    Livewire::test('pages::admin.monitor')
        ->set('locale', 'en')
        ->assertSet('closed_messages', implode("\n", Monitor::defaultClosedMessages('en')))
        ->set('closed_messages', 'Good night!')
        ->set('locale', 'de')
        ->assertSet('closed_messages', 'Good night!')
        ->set('name', 'Bar')
        ->set('slides', ['closed'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Monitor::sole()->locale)->toBe('de');

    Monitor::sole()->update(['locale' => 'en', 'closed_messages' => null]);
    expect(Monitor::sole()->closedMessages())->toBe(Monitor::defaultClosedMessages('en'))
        ->and(Monitor::defaultClosedMessages('en'))->not->toBe(Monitor::defaultClosedMessages('de'));
});

test('unknown languages never reach the translation loader', function () {
    Livewire::test('pages::admin.monitor')
        ->set('locale', '../../storage')
        ->set('locale', 'en')
        ->assertSet('closed_messages', implode("\n", Monitor::defaultClosedMessages('en')))
        ->set('locale', '../../storage')
        ->set('name', 'Bar')
        ->call('save')
        ->assertHasErrors(['locale']);

    expect(Monitor::supportedLocale('../../storage'))->toBe('de')
        ->and(Monitor::defaultClosedMessages('../../storage'))->toBe(Monitor::defaultClosedMessages('de'));
});
