<?php

use App\Models\Event;
use App\Models\Group;
use App\Support\CalendarType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => actingAsAdmin());

test('a group can be created and is synced immediately', function () {
    Http::fake(['*' => Http::response(file_get_contents(fixture('single.ics')), 200)]);

    Livewire::test('pages::admin.group')
        ->set('name', 'Kinder Chor')
        ->set('color', '#ff0000')
        ->set('caldav_url', 'https://cloud.example.org/apps/calendar/p/TOKEN1')
        ->call('save')
        ->assertHasNoErrors();

    $group = Group::sole();

    expect($group)
        ->slug->toBe('kinder-chor')
        ->caldav_url->toBe('https://cloud.example.org/remote.php/dav/public-calendars/TOKEN1/')
        ->last_synced_at->not->toBeNull();
});

test('the stored password is kept when the field is left empty', function () {
    $group = Group::factory()->withCalendar()->create();

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->assertSet('caldav_password', '')
        ->set('name', 'Neuer Name')
        ->call('save')
        ->assertHasNoErrors();

    expect($group->fresh())
        ->name->toBe('Neuer Name')
        ->caldav_password->toBe('secret');
});

test('the password is stored encrypted', function () {
    $group = Group::factory()->withCalendar()->create();

    expect(DB::table('groups')->value('caldav_password'))->not->toBe('secret')
        ->and($group->fresh()->caldav_password)->toBe('secret');
});

test('group input is validated', function () {
    Group::factory()->create(['slug' => 'chor']);

    Livewire::test('pages::admin.group')
        ->set('name', '')
        ->set('slug', 'chor')
        ->set('color', 'blau')
        ->set('caldav_url', 'kein-link')
        ->call('save')
        ->assertHasErrors(['name' => 'required', 'slug' => 'unique', 'color' => 'regex', 'caldav_url' => 'url']);
});

test('the connection can be tested', function () {
    Http::fake(['*' => Http::response(file_get_contents(fixture('multistatus.xml')), 207)]);

    Livewire::test('pages::admin.group')
        ->set('tab', 'calendar')
        ->set('caldav_url', 'https://cloud.example.org/remote.php/dav/calendars/u/c/')
        ->call('testConnection')
        ->assertSet('testFailed', false)
        ->assertSee('Verbindung erfolgreich – 5 Kalendereinträge gefunden.');
});

test('a group can be linked to Lara', function () {
    $group = Group::factory()->withCalendar()->create();
    Http::fake(['lara.example.org/*' => Http::response(file_get_contents(fixture('lara.json')))]);

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->assertSet('calendar_type', 'caldav')
        ->set('tab', 'calendar')
        ->set('calendar_type', 'lara')
        ->set('lara_urls.0', 'https://lara.example.org/api/events/keller')
        ->call('addLaraUrl')
        ->set('lara_urls.1', 'https://lara.example.org/api/events/keller')
        ->call('save')
        ->assertHasErrors(['lara_urls.1' => 'distinct'])
        ->set('lara_urls.1', 'https://lara.example.org/api/events/bar')
        ->call('addLaraUrl')
        ->call('testConnection')
        ->assertSet('testFailed', false)
        ->assertSee('3 Kalendereinträge gefunden')
        ->call('save')
        ->assertHasNoErrors();

    expect($group->fresh())
        ->calendar_type->toBe(CalendarType::Lara)
        ->caldav_url->toBeNull()
        ->lara_urls->toBe(['https://lara.example.org/api/events/keller', 'https://lara.example.org/api/events/bar'])
        ->caldav_username->toBeNull()
        ->caldav_password->toBeNull()
        ->last_synced_at->not->toBeNull();
});

test('a failing connection test shows the error', function () {
    Http::fake(['*' => Http::response('', 401)]);

    Livewire::test('pages::admin.group')
        ->set('tab', 'calendar')
        ->set('caldav_url', 'https://cloud.example.org/remote.php/dav/calendars/u/c/')
        ->call('testConnection')
        ->assertSet('testFailed', true)
        ->assertSee('Zugriff verweigert');
});

test('a group can be deleted with its events', function () {
    $group = Group::factory()->create();
    $group->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'X', 'starts_at' => now()]);

    Livewire::test('pages::admin.groups')->call('delete', $group->id);

    expect(Group::count())->toBe(0)
        ->and(Event::count())->toBe(0);
});

test('sync errors are shown on the dashboard', function () {
    $group = Group::factory()->withCalendar()->create(['name' => 'Chor']);
    Http::fake(['*' => Http::response('', 404)]);

    Livewire::test('pages::admin.dashboard')->call('syncAll');

    expect($group->fresh()->last_sync_error)->toContain('nicht gefunden');
    $this->get('/admin')->assertSee('Kalender nicht gefunden');
});

test('the public profile of a group can be edited', function () {
    Storage::fake('public');
    $group = Group::factory()->create();

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('description', 'Über uns')
        ->set('url', 'https://chor.example.org')
        ->set('social_links.instagram', ' chor ')
        ->set('social_links.mastodon', '@chor@mastodon.social')
        ->set('social_links.youtube', '')
        ->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))
        ->call('save')
        ->assertHasNoErrors();

    $group->refresh();
    expect($group)
        ->description->toBe('Über uns')
        ->url->toBe('https://chor.example.org')
        ->social_links->toBe(['instagram' => 'https://www.instagram.com/chor', 'mastodon' => 'https://mastodon.social/@chor'])
        ->logo_path->toStartWith('logos/');
    Storage::disk('public')->assertExists($group->logo_path);

    // ein neues Logo ersetzt das alte, Entfernen löscht es
    $old = $group->logo_path;
    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('logo', UploadedFile::fake()->image('neu.png'))
        ->call('save');
    Storage::disk('public')->assertMissing($old);

    $new = $group->fresh()->logo_path;
    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('removeLogo', true)
        ->call('save');
    expect($group->fresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing($new);
});

test('profile input of a group is validated', function () {
    $group = Group::factory()->create();

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('url', 'kein link')
        ->set('social_links.instagram', 'https://www.facebook.com/chor')
        ->set('social_links.mastodon', 'javascript:alert(1)')
        ->set('logo', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
        ->call('save')
        ->assertHasErrors(['url', 'social_links.instagram', 'social_links.mastodon', 'logo']);
});

test('a new group opens on its edit page', function () {
    Livewire::test('pages::admin.group')
        ->set('name', 'Chor')
        ->set('tab', 'profile')
        ->set('description', 'Über uns')
        ->call('save')
        ->assertRedirect(route('admin.groups.edit', ['group' => Group::sole()->id, 'tab' => 'profile']));

    expect(Group::sole())->name->toBe('Chor')->description->toBe('Über uns');
});

test('the page shows the tab with errors', function () {
    $group = Group::factory()->create();

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('caldav_url', 'kein-link')
        ->call('save')
        ->assertSet('tab', 'calendar')
        ->set('caldav_url', '')
        ->set('name', '')
        ->call('save')
        ->assertSet('tab', 'details')
        ->assertHasErrors(['name' => 'required']);
});

test('an invalid address of the source that is not selected does not block saving', function () {
    $group = Group::factory()->create();

    Livewire::test('pages::admin.group', ['group' => $group->id])
        ->set('caldav_url', 'kein-link')
        ->set('calendar_type', 'lara')
        ->call('save')
        ->assertHasNoErrors();

    expect($group->fresh())->caldav_url->toBeNull()->hasCalendar()->toBeFalse();
});

test('the list links to the edit pages', function () {
    $group = Group::factory()->create(['name' => 'Chor']);

    $this->get('/admin/groups')->assertOk()->assertSee(["/admin/groups/{$group->id}", '/admin/groups/create']);
    $this->get("/admin/groups/{$group->id}")->assertOk()->assertSee('<title>Chor', false);
    $this->get('/admin/groups/999')->assertNotFound();
});
