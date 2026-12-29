<?php

use App\Models\Group;
use App\Models\Location;

test('admin pages require login', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/admin', '/admin/groups', '/admin/groups/create', '/admin/groups/1', '/admin/locations', '/admin/events', '/admin/events/1', '/admin/tags', '/admin/embed', '/admin/monitors', '/admin/monitors/create', '/admin/slides', '/admin/canteens', '/admin/menus', '/admin/menus/create', '/admin/monitor-icons', '/admin/newsletter']);

test('admin pages are displayed', function (string $url, string $text) {
    actingAsAdmin();
    $group = Group::factory()->create(['name' => 'Chor']);
    Location::factory()->create(['name' => 'Gemeindesaal', 'latitude' => 52.5, 'longitude' => 13.4]);
    $group->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Chorprobe', 'location_raw' => 'Unbekannter Ort', 'starts_at' => now()->addDay()]);

    $this->get($url)->assertOk()->assertSee($text);
})->with([
    ['/admin', 'Chorprobe'],
    ['/admin/groups', 'Chor'],
    ['/admin/locations', 'Unbekannter Ort'],
    ['/admin/events', 'Chorprobe'],
    ['/admin/tags', 'Tags'],
    ['/admin/embed', 'iframe'],
    ['/admin/legal', 'Markdown'],
    ['/admin/monitors', 'Noch keine Monitore'],
    ['/admin/slides', 'Noch keine Bilder'],
    ['/admin/canteens', 'Noch keine Mensa'],
    ['/admin/menus', 'Noch keine Getränkekarten'],
    ['/admin/monitor-icons', 'wine-glass'],
    ['/admin/newsletter', 'Noch keine Adressen'],
]);
