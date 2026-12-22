<?php

use App\Services\Monitors\CanteenMenu;
use App\Services\Monitors\DwdStations;
use App\Services\Monitors\DwdWeather;
use App\Services\Monitors\NinaWarnings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

function fakeDwd(): void
{
    Http::fake([
        DwdStations::CATALOG_URL => Http::response(fixtureContents('dwd-stations.cfg')),
        DwdWeather::URL.'*' => Http::response(fixtureContents('dwd-overview.json')),
    ]);
}

test('the station catalog is parsed with readable names and decimal coordinates', function () {
    $stations = (new DwdStations)->parse(fixtureContents('dwd-stations.cfg'));

    expect($stations)->toHaveCount(3)
        ->and($stations[0])->toBe(['id' => '01025', 'name' => 'Tromsö', 'lat' => 69.6833, 'lon' => 18.9167])
        ->and($stations[2])->toBe(['id' => 'N5346', 'name' => 'Ilmenau', 'lat' => 50.6833, 'lon' => 10.9]);
});

test('stations can be searched by name and id', function () {
    fakeDwd();
    $stations = app(DwdStations::class);

    expect(array_column($stations->search('ilm'), 'id'))->toBe(['N5346'])
        ->and(array_column($stations->search('n5346'), 'name'))->toBe(['Ilmenau'])
        ->and($stations->search(' '))->toBe([])
        ->and($stations->find('10554')['name'])->toBe('Erfurt');
});

test('the dwd forecast is normalized', function () {
    fakeDwd();
    $this->travelTo(Carbon::parse('2026-12-22 00:30', 'Europe/Berlin'));

    $weather = app(DwdWeather::class)->fetch('N5346');

    expect($weather['station'])->toBe('Ilmenau')
        ->and($weather['sunrise'])->toBe('08:16')
        ->and($weather['sunset'])->toBe('16:14')
        ->and($weather['hours'])->toHaveCount(24)
        ->and($weather['hours'][0])->toMatchArray(['temperature' => 3.3, 'icon' => 'overcast', 'description' => 'Bedeckt'])
        ->and($weather['hours'][0]['time'])->toBe('2026-12-22T00:00:00+01:00')
        ->and($weather['days'])->toHaveCount(7)
        ->and($weather['days'][0])->toMatchArray(['date' => '2026-12-22', 'min' => 1.5, 'max' => 4.1, 'sunshine' => 0.8, 'icon' => 'overcast']);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), DwdWeather::URL) && $request['stationIds'] === 'N5346');
});

test('weather codes get day and night icons', function () {
    $overview = json_decode(fixtureContents('dwd-overview.json'), true)['N5346'];
    $overview['forecast1']['icon'][0] = 2;
    $overview['forecast1']['icon'][1] = 2;
    $overview['forecast1']['icon'][2] = 99;
    $overview['forecast1']['isDay'][1] = true;

    $hours = app(DwdWeather::class)->normalize($overview, null, Carbon::parse('2026-12-22 00:30', 'Europe/Berlin'))['hours'];

    expect(array_column(array_slice($hours, 0, 3), 'icon'))->toBe(['partly-cloudy-night', 'partly-cloudy-day', 'not-available']);
});

test('every weather icon is bundled for the display', function () {
    preg_match('#weather-icons/production/fill/all/\\{([^}]+)\\}\\.svg#', (string) file_get_contents(resource_path('js/monitor.js')), $match);
    $bundled = explode(',', $match[1] ?? '');
    $used = collect(DwdWeather::ICONS)
        ->flatMap(fn (array $icon) => [str_replace('%', 'day', $icon[0]), str_replace('%', 'night', $icon[0])])
        ->push(DwdWeather::UNKNOWN_ICON)
        ->unique()->sort()->values()->all();

    expect($bundled)->toBe($used);
});

test('the forecast starts at the current hour', function () {
    fakeDwd();
    $this->travelTo(Carbon::parse('2026-12-22 05:10', 'Europe/Berlin'));

    $weather = app(DwdWeather::class)->fetch('N5346');

    expect($weather['hours'][0]['time'])->toBe('2026-12-22T05:00:00+01:00');
});

test('canteen menus are parsed', function () {
    Http::fake([CanteenMenu::URL => Http::response(fixtureContents('stw-menu.html'))]);

    $menu = app(CanteenMenu::class)->fetch(46, Carbon::parse('2026-12-22'));

    expect($menu)->toHaveCount(1)
        ->and($menu[0]['title'])->toBe('Mittagessen')
        ->and($menu[0]['meals'])->toHaveCount(4)
        ->and($menu[0]['meals'][0])->toBe([
            'name' => 'Plant Based Kesselgulasch mit einem Kürbiskernbrötchen',
            'prices' => [1.8, 4.2, 5.6],
            'vegetarian' => true,
            'vegan' => true,
            'allergens' => ['So', 'Wz', 'Ro', 'Gs', 'Hf'],
        ])
        ->and($menu[0]['meals'][3]['name'])->toBe('Chicken Crossies mit Leipziger Allerlei und Pommes frites');

    Http::assertSent(fn (Request $request) => $request['resources_id'] === 46 && $request['date'] === '22.12.2026');
});

test('english canteen menus are parsed', function () {
    $menu = (new CanteenMenu)->parse(fixtureContents('stw-menu-en.html'));

    expect($menu[0]['title'])->toBe('Lunch')
        ->and($menu[0]['meals'][0])->toBe([
            'name' => 'plant-based soy goulash, pumpkin seed rolls',
            'prices' => [1.8, 4.2, 5.6],
            'vegetarian' => true,
            'vegan' => true,
            'allergens' => ['So', 'Wz', 'Ro', 'Gs', 'Hf'],
        ]);
});

test('an empty menu page yields no groups', function () {
    expect((new CanteenMenu)->parse('<div>Heute geschlossen</div>'))->toBe([]);
});

test('nina warnings are read in german without html', function () {
    Http::fake([
        NinaWarnings::URL.'/dashboard/*' => Http::response(fixtureContents('nina-dashboard.json')),
        NinaWarnings::URL.'/warnings/*' => Http::response(fixtureContents('nina-warning.json')),
    ]);

    $warnings = app(NinaWarnings::class)->fetch('100420000000');

    expect($warnings)->toHaveCount(1)
        ->and($warnings[0]['identifier'])->toBe('mow.DE-SL-SLS-W038-20260904-000')
        ->and($warnings[0]['severity'])->toBe('Minor')
        ->and($warnings[0]['title'])->toStartWith('1. AKTUALISIERUNG: Bakteriologische Beeinträchtigung')
        ->and($warnings[0]['description'])->not->toContain('<')
        ->and($warnings[0]['onset'])->toBeInstanceOf(Carbon::class)
        ->and($warnings[0]['expires'])->toBeNull();
});

test('cancelled nina warnings are skipped', function () {
    $dashboard = json_decode(fixtureContents('nina-dashboard.json'), true);
    $dashboard[0]['payload']['data']['msgType'] = 'Cancel';
    Http::fake([NinaWarnings::URL.'/dashboard/*' => Http::response($dashboard)]);

    expect(app(NinaWarnings::class)->fetch('100420000000'))->toBe([]);
    Http::assertSentCount(1);
});
