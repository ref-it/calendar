<?php

use App\Models\Event;
use App\Models\Group;
use App\Models\LegalText;
use App\Support\Locale;
use Livewire\Livewire;

test('the language follows the browser', function (string $header, string $locale, string $text) {
    $this->get('/groups', ['Accept-Language' => $header])->assertOk()
        ->assertSee('<html lang="'.$locale.'"', false)
        ->assertSee($text);
})->with([
    'Deutsch' => ['de-DE,de;q=0.9,en;q=0.8', 'de', 'Gruppen'],
    'Englisch' => ['en-US,en;q=0.9,de;q=0.8', 'en', 'Groups'],
    'andere mit Englisch' => ['fr-FR,fr;q=0.9,en;q=0.8', 'en', 'Groups'],
    'unbekannt' => ['fr', 'de', 'Gruppen'],
]);

test('the chosen language is kept', function () {
    $this->from('/locations?a=1')->get('/language/en')->assertRedirect('/locations?a=1')->assertCookie(Locale::COOKIE, 'en');
    $this->withCookie(Locale::COOKIE, 'en')->get('/groups')->assertSee('Groups');
    $this->withCookie(Locale::COOKIE, 'xx')->get('/groups')->assertSee('Gruppen');

    $this->get('/language/fr')->assertNotFound();
    $this->from('https://example.org/evil')->get('/language/en')->assertRedirect(route('home'));
});

test('embeds use the language of the link, not of the browser', function () {
    $this->get('/embed', ['Accept-Language' => 'en'])->assertSee('lang="de"', false)->assertSee('Weitere Veranstaltungen');
    $this->get('/embed?lang=en')->assertSee('lang="en"', false)->assertSee('More events');
    $this->get('/embed?lang=fr')->assertSee('lang="de"', false);
});

test('titles, dates and legal links are translated', function () {
    $group = Group::factory()->create(['slug' => 'chor']);
    LegalText::create(['type' => 'imprint', 'content' => 'Text']);
    $event = Event::create([
        'group_id' => $group->id, 'uid' => 'a', 'instance_key' => 'a', 'title' => 'Konzert',
        'starts_at' => '2027-03-11 19:30', 'ends_at' => '2027-03-11 21:30',
    ]);
    $english = ['Accept-Language' => 'en'];

    $this->get('/', $english)->assertSee('<title>Calendar – ', false)->assertSee('Legal notice');
    $this->get("/events/{$event->id}", $english)->assertSee('Thu, 19:30 to 21:30')->assertDontSee('Uhr');
    $this->get('/imprint', $english)->assertSee('<title>Legal notice – ', false);
});

test('the administration is translated', function () {
    actingAsAdmin();
    $event = Group::factory()->create()->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Party', 'starts_at' => now()->addDay()]);
    $eventPages = array_map(fn (string $tab) => "/events/{$event->id}?tab={$tab}", ['details', 'happy-hours', 'menus', 'closing']);

    $monitorPages = array_map(fn (string $tab) => "/monitors/create?tab={$tab}", ['settings', 'contents', 'events', 'bar', 'weather', 'canteen', 'media']);

    foreach ([...$eventPages, ...$monitorPages, '', '/events', '/embed', '/monitors', '/slides', '/menus', '/groups', '/locations', '/tags', '/newsletter', '/legal', '/canteens', '/monitor-icons'] as $path) {
        $this->get("/admin{$path}", ['Accept-Language' => 'en'])->assertOk()->assertSee('lang="en"', false)->assertDontSee(['Speichern', 'Veranstaltungen', 'Löschen']);
    }
});

test('the embed generator offers the language', function () {
    actingAsAdmin();

    expect(Livewire::test('pages::admin.embed')->set('lang', 'en')->instance()->url())->toBe(url('/embed').'?lang=en');
});
