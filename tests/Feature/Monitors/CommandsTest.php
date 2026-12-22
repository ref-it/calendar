<?php

use App\Events\MonitorUpdated;
use App\Models\Canteen;
use App\Models\Monitor;
use App\Models\Warning;
use App\Models\WeatherForecast;
use App\Services\Monitors\CanteenMenu;
use App\Services\Monitors\DwdStations;
use App\Services\Monitors\DwdWeather;
use App\Services\Monitors\NinaWarnings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function fakeNina(): void
{
    Http::fake([
        NinaWarnings::URL.'/dashboard/*' => Http::response(fixtureContents('nina-dashboard.json')),
        NinaWarnings::URL.'/warnings/*' => Http::response(fixtureContents('nina-warning.json')),
    ]);
}

test('weather is fetched once per station and the monitors are notified', function () {
    Http::fake([
        DwdStations::CATALOG_URL => Http::response(fixtureContents('dwd-stations.cfg')),
        DwdWeather::URL.'*' => Http::response(fixtureContents('dwd-overview.json')),
    ]);
    $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Europe/Berlin'));
    $foyer = Monitor::create(['name' => 'Foyer', 'slides' => ['weather'], 'dwd_station_id' => 'N5346']);
    Monitor::create(['name' => 'Mensa', 'slides' => ['weather'], 'dwd_station_id' => 'N5346']);
    Monitor::create(['name' => 'Ohne Wetter', 'slides' => ['events']]);
    Event::fake([MonitorUpdated::class]);

    $this->artisan('monitors:weather')->assertSuccessful();

    expect(WeatherForecast::find('N5346')->data['station'])->toBe('Ilmenau');
    Http::assertSentCount(2);
    Event::assertDispatchedTimes(MonitorUpdated::class, 2);
    Event::assertDispatched(MonitorUpdated::class, fn (MonitorUpdated $event) => $event->monitor->is($foyer));
});

test('a failing weather request is reported', function () {
    Sleep::fake();
    Http::fake([
        DwdStations::CATALOG_URL => Http::response(fixtureContents('dwd-stations.cfg')),
        DwdWeather::URL.'*' => Http::response('', 500),
    ]);
    Monitor::create(['name' => 'Foyer', 'slides' => ['weather'], 'dwd_station_id' => 'N5346']);

    $this->artisan('monitors:weather')->assertFailed();
    expect(WeatherForecast::count())->toBe(0);
});

test('warnings are stored and outdated ones removed', function () {
    fakeNina();
    Monitor::create(['name' => 'Foyer', 'slides' => ['events'], 'nina_ars' => '100420000000']);
    Warning::create(['ars' => '100420000000', 'identifier' => 'alt', 'title' => 'Alt']);
    Warning::create(['ars' => '999999999999', 'identifier' => 'fremd', 'title' => 'Andere Region']);
    Event::fake([MonitorUpdated::class]);

    $this->artisan('monitors:warnings')->assertSuccessful();

    expect(Warning::pluck('identifier')->all())->toBe(['mow.DE-SL-SLS-W038-20260904-000']);
    Event::assertDispatchedTimes(MonitorUpdated::class, 1);
});

test('unchanged warnings do not notify the monitors', function () {
    fakeNina();
    Monitor::create(['name' => 'Foyer', 'slides' => ['events'], 'nina_ars' => '100420000000']);
    $this->artisan('monitors:warnings')->assertSuccessful();
    Event::fake([MonitorUpdated::class]);

    $this->artisan('monitors:warnings')->assertSuccessful();

    Event::assertNotDispatched(MonitorUpdated::class);
});

test('canteen menus are fetched for canteens shown on a monitor', function () {
    Http::fake([CanteenMenu::URL => Http::response(fixtureContents('stw-menu.html'))]);
    $used = Canteen::create(['name' => 'Mensa Ehrenberg', 'external_id' => 46]);
    $unused = Canteen::create(['name' => 'Cafeteria', 'external_id' => 47]);
    Monitor::create(['name' => 'Foyer', 'slides' => ['canteen']])->canteens()->attach($used);

    $this->artisan('monitors:canteens')->assertSuccessful();

    expect($used->fresh()->todaysMenu()[0]['meals'])->toHaveCount(4)
        ->and($unused->fresh()->menu)->toBeNull();
    Http::assertSentCount(1);
});

test('english canteen menus are fetched alongside the german ones', function () {
    Http::fake(fn (Request $request) => Http::response(fixtureContents($request['resources_id'] === 597 ? 'stw-menu-en.html' : 'stw-menu.html')));
    $canteen = Canteen::create(['name' => 'Mensa Ehrenberg', 'external_id' => 46, 'english_external_id' => 597]);
    Monitor::create(['name' => 'Foyer', 'slides' => ['canteen']])->canteens()->attach($canteen);

    $this->artisan('monitors:canteens')->assertSuccessful();

    expect($canteen->fresh()->todaysMenu('de')[0]['title'])->toBe('Mittagessen')
        ->and($canteen->fresh()->todaysMenu('en')[0]['title'])->toBe('Lunch');
    Http::assertSentCount(2);
});

test('the jobs are scheduled', function () {
    $commands = collect(app(Schedule::class)->events())->map->command->implode(' ');

    expect($commands)->toContain('monitors:weather')->toContain('monitors:warnings')->toContain('monitors:canteens');
});
