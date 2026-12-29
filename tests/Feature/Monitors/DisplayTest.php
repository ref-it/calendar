<?php

use App\Models\Canteen;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Menu;
use App\Models\Monitor;
use App\Models\MonitorIcon;
use App\Models\Slide;
use App\Models\Tag;
use App\Models\Warning;
use App\Models\WeatherForecast;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo('2027-03-01 12:00:00');
    $this->monitor = Monitor::create(['name' => 'Foyer', 'slides' => ['events']]);
});

function monitorEvent(Group $group, string $title, string $start, array $attributes = []): Event
{
    return $group->events()->create([
        'uid' => $title, 'instance_key' => sha1($title), 'title' => $title,
        'starts_at' => $start, 'ends_at' => now()->parse($start)->addHour(), ...$attributes,
    ]);
}

function monitorData(Monitor $monitor): array
{
    return test()->getJson(route('monitors.data', $monitor))->assertOk()->json();
}

test('the display is reachable only with its token', function () {
    $this->get('/display/'.$this->monitor->token)
        ->assertOk()
        ->assertSee('monitorDisplay', false)
        ->assertSee(str_replace('/', '\\/', route('monitors.data', $this->monitor)), false)
        ->assertHeader('Content-Security-Policy');

    $this->get('/display/falsch')->assertNotFound();
    $this->getJson('/display/falsch/data.json')->assertNotFound();
});

test('a new token invalidates the old address', function () {
    $old = $this->monitor->token;
    $this->monitor->forceFill(['token' => Monitor::newToken()])->save();

    $this->get('/display/'.$old)->assertNotFound();
    $this->get($this->monitor->url())->assertOk();
});

test('the channel name does not reveal the token', function () {
    expect($this->monitor->channel())->toStartWith('monitor.')->not->toContain($this->monitor->token);
});

test('fetching data marks the monitor as seen and is not cached', function () {
    $this->getJson(route('monitors.data', $this->monitor))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonMissing(['token' => $this->monitor->token]);

    expect($this->monitor->fresh()->last_seen_at->equalTo(now()))->toBeTrue();
});

test('upcoming public events are shown within the configured range and limit', function () {
    $group = Group::factory()->create(['name' => 'Chor']);
    $hidden = Group::factory()->create(['is_public' => false]);
    monitorEvent($group, 'Gestern', '2027-02-28 18:00');
    monitorEvent($group, 'Probe', '2027-03-02 18:00');
    monitorEvent($group, 'Konzert', '2027-03-05 18:00');
    monitorEvent($group, 'Viel später', '2027-04-30 18:00');
    monitorEvent($hidden, 'Intern', '2027-03-03 18:00');

    $this->monitor->update(['event_days' => 14]);
    expect(array_column(monitorData($this->monitor)['events'], 'title'))->toBe(['Probe', 'Konzert']);

    $this->monitor->update(['event_limit' => 1]);
    expect(array_column(monitorData($this->monitor)['events'], 'title'))->toBe(['Probe']);
});

test('events can be filtered by group, location and tag', function () {
    $chor = Group::factory()->create();
    $sport = Group::factory()->create();
    $halle = Location::factory()->create();
    $tag = Tag::create(['name' => 'Konzert', 'slug' => 'konzert']);
    monitorEvent($chor, 'Probe', '2027-03-02 18:00');
    monitorEvent($chor, 'Konzert', '2027-03-03 18:00', ['location_id' => $halle->id])->tags()->attach($tag);
    monitorEvent($sport, 'Training', '2027-03-04 18:00', ['location_id' => $halle->id]);

    $titles = fn (array $filter) => array_column(monitorData(tap($this->monitor)->update($filter))['events'], 'title');

    expect($titles(['group_ids' => [$chor->id]]))->toBe(['Probe', 'Konzert'])
        ->and($titles(['group_ids' => null, 'location_ids' => [$halle->id]]))->toBe(['Konzert', 'Training'])
        ->and($titles(['location_ids' => [$halle->id], 'group_ids' => [$chor->id]]))->toBe(['Konzert'])
        ->and($titles(['group_ids' => null, 'location_ids' => null, 'tag_ids' => [$tag->id]]))->toBe(['Konzert']);
});

test('events get an icon from the keyword rules', function () {
    MonitorIcon::query()->delete();
    MonitorIcon::create(['keywords' => 'Wein, Wine', 'icon' => 'wine-glass', 'sort_order' => 0]);
    MonitorIcon::create(['keywords' => 'Konzert', 'icon' => 'music', 'sort_order' => 1]);
    $group = Group::factory()->create(['name' => 'Chor']);
    monitorEvent($group, 'Weinabend', '2027-03-02 18:00');
    monitorEvent($group, 'Sommerfest', '2027-03-03 18:00')->tags()->attach(Tag::create(['name' => 'Konzert', 'slug' => 'konzert']));
    monitorEvent($group, 'Schweinerei', '2027-03-04 18:00');

    $events = monitorData($this->monitor)['events'];

    expect(array_column($events, 'icon'))->toBe(['wine-glass', 'music', null])
        ->and($events[0]['group']['name'])->toBe('Chor');
});

test('only selected slide types are delivered', function () {
    WeatherForecast::create(['station_id' => 'N5346', 'data' => ['station' => 'Ilmenau'], 'fetched_at' => now()]);
    monitorEvent(Group::factory()->create(), 'Probe', '2027-03-02 18:00');
    $this->monitor->update(['slides' => ['forecast', 'unbekannt'], 'dwd_station_id' => 'N5346']);

    $data = monitorData($this->monitor);

    expect($data['slides'])->toBe(['forecast'])
        ->and($data['events'])->toBe([])
        ->and($data['weather']['station'])->toBe('Ilmenau');
});

test('only todays canteen menus are delivered', function () {
    $menu = [['title' => 'Mittagessen', 'meals' => [['name' => 'Suppe', 'prices' => [1.5], 'vegetarian' => true, 'vegan' => false, 'allergens' => []]]]];
    $today = Canteen::create(['name' => 'Ehrenberg', 'external_id' => 46]);
    $today->forceFill(['menu' => $menu, 'menu_date' => today()])->save();
    $old = Canteen::create(['name' => 'Alt', 'external_id' => 47]);
    $old->forceFill(['menu' => $menu, 'menu_date' => today()->subDay()])->save();
    $this->monitor->update(['slides' => ['canteen']]);
    $this->monitor->canteens()->attach([$today->id, $old->id]);

    expect(monitorData($this->monitor)['canteens'])->toBe([['name' => 'Ehrenberg', 'groups' => $menu]]);
});

test('english monitors get the english canteen menu if there is one', function () {
    $german = [['title' => 'Mittagessen', 'meals' => [['name' => 'Suppe', 'prices' => [1.5], 'vegetarian' => true, 'vegan' => false, 'allergens' => []]]]];
    $english = [['title' => 'Lunch', 'meals' => [['name' => 'Soup', 'prices' => [1.5], 'vegetarian' => true, 'vegan' => false, 'allergens' => []]]]];
    $both = Canteen::create(['name' => 'Ehrenberg', 'external_id' => 46, 'english_external_id' => 597]);
    $both->forceFill(['menu' => $german, 'english_menu' => $english, 'menu_date' => today()])->save();
    $germanOnly = Canteen::create(['name' => 'Röntgenbau', 'external_id' => 47]);
    $germanOnly->forceFill(['menu' => $german, 'menu_date' => today()])->save();
    $this->monitor->update(['slides' => ['canteen'], 'locale' => 'en']);
    $this->monitor->canteens()->attach([$both->id, $germanOnly->id]);

    expect(monitorData($this->monitor)['canteens'])->toBe([
        ['name' => 'Ehrenberg', 'groups' => $english],
        ['name' => 'Röntgenbau', 'groups' => $german],
    ]);
});

test('media slides respect their date range and enabled state', function () {
    $slides = collect([
        ['name' => 'Immer'],
        ['name' => 'Aus', 'is_enabled' => false],
        ['name' => 'Vorbei', 'ends_on' => '2027-02-28'],
        ['name' => 'Bald', 'starts_on' => '2027-03-02'],
        ['name' => 'Montags', 'weekdays' => [1], 'start_time' => '08:00', 'end_time' => '10:00'],
    ])->map(fn (array $attributes) => Slide::create(['type' => 'image', ...$attributes]));
    $slides->each(fn (Slide $slide) => $slide->sources()->create(['path' => 'slides/'.$slide->id.'.png', 'mime_type' => 'image/png', 'width' => 1920, 'height' => 1080]));
    $this->monitor->update(['slides' => ['media']]);
    $this->monitor->mediaSlides()->attach($slides->pluck('id'));

    $media = collect(monitorData($this->monitor)['media']);

    expect($media->pluck('id')->all())->toBe([$slides[0]->id, $slides[4]->id])
        ->and($media[1])->toMatchArray(['weekdays' => [1], 'start' => '08:00', 'end' => '10:00'])
        ->and($media[0]['sources'][0])->toMatchArray(['type' => 'image/png', 'width' => 1920]);
});

test('active warnings of the region are delivered', function () {
    $this->monitor->update(['nina_ars' => '160700000000']);
    Warning::create(['ars' => '160700000000', 'identifier' => 'a', 'title' => 'Glätte', 'severity' => 'Minor', 'onset' => now()->addHour()]);
    Warning::create(['ars' => '160700000000', 'identifier' => 'b', 'title' => 'Sturm', 'severity' => 'Severe', 'onset' => now()->addMinute(), 'expires' => '2027-03-02 18:00:00']);
    Warning::create(['ars' => '160700000000', 'identifier' => 'c', 'title' => 'Vorbei', 'expires' => now()->subMinute()]);
    Warning::create(['ars' => '999999999999', 'identifier' => 'd', 'title' => 'Woanders']);

    expect(monitorData($this->monitor)['warnings'])->toBe([
        ['title' => 'Sturm', 'description' => null, 'severe' => true, 'expires' => Carbon::parse('2027-03-02 18:00:00')->toIso8601String()],
        ['title' => 'Glätte', 'description' => null, 'severe' => false, 'expires' => null],
    ]);
});

test('the data endpoint is rate limited', function () {
    foreach (range(1, 60) as $i) {
        $this->getJson(route('monitors.data', $this->monitor));
    }

    $this->getJson(route('monitors.data', $this->monitor))->assertTooManyRequests();
});

test('happy hours are delivered only when enabled and match the chosen groups and locations', function () {
    $club = Group::factory()->create(['name' => 'Club', 'color' => '#ff0000']);
    $choir = Group::factory()->create(['name' => 'Chor']);
    $hidden = Group::factory()->create(['is_public' => false]);
    $cellar = Location::factory()->create(['name' => 'Keller']);

    $happyHour = fn (Event $event, string $drink, string $start, string $end) => $event->happyHours()->create([
        'drink' => $drink, 'price' => '2 €', 'starts_at' => $start, 'ends_at' => $end,
    ]);

    $party = monitorEvent($club, 'Party', '2027-03-01 11:00', ['location_id' => $cellar->id, 'ends_at' => '2027-03-02 03:00']);
    $happyHour($party, 'Bier', '2027-03-01 11:30', '2027-03-01 13:00');
    $happyHour($party, 'Cocktails', '2027-03-01 22:00', '2027-03-01 23:00');
    $happyHour($party, 'Vorbei', '2027-03-01 10:00', '2027-03-01 11:00');
    $happyHour($party, 'Übermorgen', '2027-03-03 20:00', '2027-03-03 21:00');
    $happyHour(monitorEvent($choir, 'Probe', '2027-03-01 18:00'), 'Sekt', '2027-03-01 18:00', '2027-03-01 19:00');
    $happyHour(monitorEvent($club, 'Abgesagt', '2027-03-01 18:00', ['status' => Event::STATUS_CANCELLED]), 'Wein', '2027-03-01 18:00', '2027-03-01 19:00');
    $happyHour(monitorEvent($hidden, 'Intern', '2027-03-01 18:00'), 'Schnaps', '2027-03-01 18:00', '2027-03-01 19:00');

    expect(monitorData($this->monitor)['happyHours'])->toBe([]);

    $this->monitor->update(['slides' => ['events', 'happy_hours']]);
    expect(array_column(monitorData($this->monitor)['happyHours'], 'drink'))->toBe(['Bier', 'Sekt', 'Cocktails']);

    $this->monitor->update(['bar_group_ids' => [$club->id]]);
    $data = monitorData($this->monitor);
    expect(array_column($data['happyHours'], 'drink'))->toBe(['Bier', 'Cocktails'])
        ->and($data['happyHours'][0])->toMatchArray([
            'start' => Carbon::parse('2027-03-01 11:30')->toIso8601String(),
            'end' => Carbon::parse('2027-03-01 13:00')->toIso8601String(),
            'price' => '2 €',
            'info' => null,
            'icon' => 'beer-mug-empty',
            'color' => '#ff0000',
        ]);

    $this->monitor->update(['bar_group_ids' => null, 'bar_location_ids' => [$cellar->id]]);
    expect(array_column(monitorData($this->monitor)['happyHours'], 'drink'))->toBe(['Bier', 'Cocktails']);
});

test('slides are delivered in the order of the monitor', function () {
    $this->monitor->update(['slides' => ['media', 'happy_hours', 'unbekannt', 'events']]);

    expect(monitorData($this->monitor)['slides'])->toBe(['media', 'happy_hours', 'events']);
});

test('existing monitors keep their previous order', function () {
    $this->monitor->update(['slides' => ['media', 'happy_hours', 'events', 'closing']]);

    (require database_path('migrations/2026_12_29_100000_order_monitor_slides.php'))->up();

    expect($this->monitor->fresh()->slides)->toBe(['closing', 'happy_hours', 'events', 'media']);
});

test('last rounds are delivered for announced events within the bar filters', function () {
    $club = Group::factory()->create(['color' => '#ff0000']);
    $choir = Group::factory()->create();
    $party = fn (Group $group, string $title, string $end, array $attributes = []) => monitorEvent($group, $title, '2027-03-01 10:00', ['ends_at' => $end, 'last_round' => true, ...$attributes]);

    $party($club, 'Läuft', '2027-03-01 12:30');
    $party($club, 'Bestellschluss vorbei', '2027-03-01 12:10');
    $party($club, 'Heute Nacht', '2027-03-02 02:00');
    $party($club, 'Ohne Ankündigung', '2027-03-01 20:00', ['last_round' => false]);
    $party($club, 'Abgesagt', '2027-03-01 20:00', ['status' => Event::STATUS_CANCELLED]);
    $party($choir, 'Chor', '2027-03-01 21:00');

    expect(monitorData($this->monitor)['lastRounds'])->toBe([]);

    $this->monitor->update(['slides' => ['last_round'], 'bar_group_ids' => [$club->id]]);
    $data = monitorData($this->monitor);

    expect(array_map(fn (int $id) => Event::find($id)->title, array_column($data['lastRounds'], 'id')))->toBe(['Läuft', 'Heute Nacht'])
        ->and($data['lastRounds'][0])->toMatchArray([
            'start' => Carbon::parse('2027-03-01 12:00')->toIso8601String(),
            'end' => Carbon::parse('2027-03-01 12:15')->toIso8601String(),
            'color' => '#ff0000',
        ]);
});

test('closings are delivered with their time windows and messages', function () {
    $club = Group::factory()->create(['color' => '#ff0000']);
    $bar = fn (string $title, string $end, array $attributes = []) => monitorEvent($club, $title, '2027-03-01 08:00', ['ends_at' => $end, 'closing' => true, ...$attributes]);

    $bar('Gerade zu', '2027-03-01 11:45');
    $bar('Lange zu', '2027-03-01 11:20');
    $bar('Heute Nacht', '2027-03-02 02:00');
    $bar('Ohne Ankündigung', '2027-03-01 20:00', ['closing' => false]);

    expect(monitorData($this->monitor))->closings->toBe([])->closedMessages->toBe([]);

    $this->monitor->update(['slides' => ['closing', 'closed'], 'closed_messages' => ['Gute Nacht!']]);
    $data = monitorData($this->monitor);

    expect(array_map(fn (int $id) => Event::find($id)->title, array_column($data['closings'], 'id')))->toBe(['Gerade zu', 'Heute Nacht'])
        ->and($data['closedMessages'])->toBe(['Gute Nacht!'])
        ->and($data['closings'][0])->toMatchArray([
            'color' => '#ff0000',
            'closing' => ['start' => Carbon::parse('2027-03-01 11:30')->toIso8601String(), 'end' => Carbon::parse('2027-03-01 11:45')->toIso8601String()],
            'closed' => ['start' => Carbon::parse('2027-03-01 11:45')->toIso8601String(), 'end' => Carbon::parse('2027-03-01 12:15')->toIso8601String()],
        ]);
});

test('the display uses the language of the monitor', function () {
    $this->get($this->monitor->url())
        ->assertOk()
        ->assertSee('<html lang="de"', false)
        ->assertSee('wird geladen');

    $this->monitor->update(['locale' => 'en']);

    $this->get($this->monitor->url())
        ->assertOk()
        ->assertSee('<html lang="en"', false)
        ->assertSee('loading')
        ->assertSee('Source: NINA')
        ->assertSee('Last call!')
        ->assertDontSee('wird geladen');
});

test('menus of current and upcoming bar events are delivered', function () {
    $group = Group::factory()->create(['color' => '#ff0000']);
    $menu = Menu::create(['name' => 'Cocktails', 'icon' => 'martini-glass', 'products' => [
        ['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']], 'special' => true],
        ['name' => 'Alt', 'sizes' => [['price' => '1']], 'disabled' => true],
    ]]);
    $empty = Menu::create(['name' => 'Leer', 'products' => [['name' => 'Alt', 'sizes' => [['price' => '1']], 'disabled' => true]]]);
    $running = monitorEvent($group, 'Cocktailabend', '2027-03-01 11:00', ['ends_at' => '2027-03-01 23:00']);
    $over = monitorEvent($group, 'Gestern', '2027-02-28 20:00', ['ends_at' => '2027-03-01 01:00']);
    $later = monitorEvent($group, 'Nächste Woche', '2027-03-08 20:00', ['ends_at' => '2027-03-08 23:00']);
    foreach ([$running, $over, $later] as $event) {
        $event->menus()->attach([$menu->id, $empty->id]);
    }

    expect(monitorData($this->monitor)['menus'])->toBe([]);

    $this->monitor->update(['slides' => ['menus']]);

    expect(monitorData($this->monitor)['menus'])->toBe([[
        'id' => $menu->id,
        'start' => '2027-03-01T11:00:00+01:00',
        'end' => '2027-03-01T23:00:00+01:00',
        'color' => '#ff0000',
        'name' => 'Cocktails',
        'icon' => 'martini-glass',
        'currency' => '€',
        'products' => [['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']], 'special' => true]],
    ]]);
});
