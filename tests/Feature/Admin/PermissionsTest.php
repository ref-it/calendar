<?php

use App\Models\Group;
use App\Models\Menu;
use App\Models\Monitor;
use App\Models\Slide;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    config(['calendar.auth.oidc.admin_groups' => ['kalender-admins']]);
    $this->travelTo('2027-03-01 12:00:00');
});

function actingAsMember(string ...$groups): User
{
    $user = User::factory()->create(['oidc_groups' => $groups]);
    test()->actingAs($user);

    return $user;
}

function menuFor(string $name, ?array $groups): Menu
{
    return Menu::create(['name' => $name, 'currency' => '€', 'products' => [['name' => 'Mojito', 'price' => '6,50']], 'oidc_groups' => $groups]);
}

test('without admin groups every user is an admin', function () {
    config(['calendar.auth.oidc.admin_groups' => []]);

    expect(User::factory()->create()->isAdmin())->toBeTrue();
});

test('only members of the admin groups are admins', function () {
    expect(User::factory()->create(['oidc_groups' => ['kalender-admins', 'bar']])->isAdmin())->toBeTrue()
        ->and(User::factory()->create(['oidc_groups' => ['bar']])->isAdmin())->toBeFalse()
        ->and(User::factory()->create()->isAdmin())->toBeFalse();
});

test('admin-only pages are forbidden for other users', function (string $url) {
    actingAsMember('bar');

    $this->get($url)->assertForbidden();
})->with(['/admin/groups', '/admin/locations', '/admin/tags', '/admin/legal', '/admin/canteens', '/admin/monitor-icons', '/admin/newsletter']);

test('other users see the pages for their own content without admin links', function (string $url) {
    actingAsMember('bar');

    $this->get($url)->assertOk()->assertDontSee(route('admin.canteens'))->assertDontSee(route('admin.groups'));
})->with(['/admin', '/admin/events', '/admin/embed', '/admin/monitors', '/admin/slides', '/admin/menus']);

test('users only see and manage menus of their groups', function () {
    actingAsMember('bar');
    $own = menuFor('Cocktails', ['bar']);
    $foreign = menuFor('Weine', ['weinkeller']);

    Livewire::test('pages::admin.menus')
        ->assertSee('Cocktails')
        ->assertDontSee('Weine')
        ->call('edit', $own->id)
        ->assertSet('oidc_group_choices', ['bar'])
        ->assertHasNoErrors();

    Livewire::test('pages::admin.menus')->call('edit', $foreign->id)->assertNotFound();
    Livewire::test('pages::admin.menus')->call('delete', $foreign->id)->assertNotFound();
    Livewire::test('pages::admin.menus')
        ->set('editingId', $foreign->id)
        ->set('name', 'Übernommen')
        ->set('products', [['name' => 'Wasser', 'size' => '', 'price' => '1', 'size2' => '', 'price2' => '', 'special' => false, 'disabled' => false]])
        ->set('oidc_group_choices', ['bar'])
        ->call('save')
        ->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Weine');
});

test('new content belongs to the chosen groups of the user', function () {
    actingAsMember('bar', 'technik');

    Livewire::test('pages::admin.menus')
        ->call('create')
        ->assertSet('oidc_group_choices', ['bar', 'technik'])
        ->set('name', 'Cocktails')
        ->set('products.0.name', 'Mojito')
        ->set('products.0.price', '6,50')
        ->set('oidc_group_choices', ['technik', 'kalender-admins'])
        ->call('save')
        ->assertHasErrors('oidc_group_choices.1')
        ->set('oidc_group_choices', [])
        ->call('save')
        ->assertHasErrors('oidc_group_choices')
        ->set('oidc_group_choices', ['bar'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Menu::sole()->oidc_groups)->toBe(['bar']);
});

test('groups the user is not a member of are kept', function () {
    actingAsMember('bar', 'technik');
    $menu = menuFor('Cocktails', ['bar', 'weinkeller']);

    Livewire::test('pages::admin.menus')
        ->call('edit', $menu->id)
        ->assertSet('oidc_group_choices', ['bar'])
        ->set('oidc_group_choices', ['technik'])
        ->call('save')
        ->assertHasNoErrors();

    expect($menu->fresh()->oidc_groups)->toBe(['weinkeller', 'technik']);
});

test('admins assign any groups', function () {
    actingAsMember('kalender-admins');
    $menu = menuFor('Cocktails', null);

    Livewire::test('pages::admin.menus')
        ->call('edit', $menu->id)
        ->set('oidc_groups', ' bar, weinkeller ,,bar')
        ->call('save')
        ->assertHasNoErrors();

    expect($menu->fresh()->oidc_groups)->toBe(['bar', 'weinkeller']);

    Livewire::test('pages::admin.menus')
        ->call('edit', $menu->id)
        ->assertSet('oidc_groups', 'bar, weinkeller')
        ->set('oidc_groups', '')
        ->call('save');

    expect($menu->fresh()->oidc_groups)->toBeNull();
});

test('users only manage their monitors and keep foreign media on them', function () {
    actingAsMember('bar');
    $own = Monitor::create(['name' => 'Bar', 'slides' => ['media'], 'oidc_groups' => ['bar']]);
    $foreign = Monitor::create(['name' => 'Eingang', 'slides' => ['media']]);
    $ownSlide = Slide::create(['name' => 'Cocktailabend', 'type' => 'image', 'oidc_groups' => ['bar']]);
    $foreignSlide = Slide::create(['name' => 'Semesterstart', 'type' => 'image']);
    $own->mediaSlides()->attach($foreignSlide);

    Livewire::test('pages::admin.monitors')
        ->assertSee('Bar')
        ->assertDontSee('Eingang');

    Livewire::test('pages::admin.monitor', ['monitor' => $own->id])
        ->set('tab', 'media')
        ->assertSee('Cocktailabend')
        ->assertDontSee('Semesterstart')
        ->set('media_ids', [(string) $ownSlide->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($own->mediaSlides()->pluck('slides.id')->sort()->values()->all())->toBe([$ownSlide->id, $foreignSlide->id]);

    $this->get("/admin/monitors/{$own->id}")->assertOk();
    $this->get("/admin/monitors/{$foreign->id}")->assertNotFound();
    $this->get('/admin/monitors/create')->assertOk();

    foreach (['regenerate', 'delete'] as $action) {
        Livewire::test('pages::admin.monitors')->call($action, $foreign->id)->assertNotFound();
    }

    expect($foreign->fresh())->not->toBeNull();
});

test('users without groups cannot create monitors', function () {
    actingAsMember();

    $this->get('/admin/monitors/create')->assertForbidden();
});

test('users only manage their media and put it on their monitors', function () {
    actingAsMember('bar');
    $own = Monitor::create(['name' => 'Bar', 'slides' => ['media'], 'oidc_groups' => ['bar']]);
    $foreign = Monitor::create(['name' => 'Eingang', 'slides' => ['media']]);
    $slide = Slide::create(['name' => 'Cocktailabend', 'type' => 'image', 'oidc_groups' => ['bar']]);
    $slide->sources()->create(['path' => 'slides/a.png', 'mime_type' => 'image/png']);
    $slide->monitors()->attach($foreign);
    $foreignSlide = Slide::create(['name' => 'Semesterstart', 'type' => 'image']);

    Livewire::test('pages::admin.slides')
        ->assertSee('Cocktailabend')
        ->assertDontSee('Semesterstart')
        ->call('edit', $slide->id)
        ->set('monitor_ids', [(string) $own->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($slide->monitors()->pluck('monitors.id')->sort()->values()->all())->toBe([$own->id, $foreign->id]);

    foreach (['edit', 'toggle', 'delete'] as $action) {
        Livewire::test('pages::admin.slides')->call($action, $foreignSlide->id)->assertNotFound();
    }
});

test('users only change bar settings of events of their groups', function () {
    actingAsMember('bar');
    $bar = Group::factory()->create(['name' => 'Bar', 'oidc_groups' => ['bar']]);
    $choir = Group::factory()->create(['name' => 'Chor']);
    $party = $bar->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'Cocktailabend', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(5)]);
    $rehearsal = $choir->events()->create(['uid' => 'b', 'instance_key' => 'b', 'title' => 'Chorprobe', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(3)]);
    $own = menuFor('Cocktails', ['bar']);
    $foreign = menuFor('Weine', ['weinkeller']);
    $party->menus()->attach($foreign);

    Livewire::test('pages::admin.events')
        ->assertSee('Cocktailabend')
        ->assertDontSee('Chorprobe');

    Livewire::test('pages::admin.event', ['event' => $party->id])
        ->set('menuIds', [(string) $own->id])
        ->set('lastRound', true)
        ->call('save');

    expect($party->menus()->pluck('menus.id')->sort()->values()->all())->toBe([$own->id, $foreign->id])
        ->and($party->fresh()->last_round)->toBeTrue();

    $this->get("/admin/events/{$party->id}")->assertOk();
    $this->get("/admin/events/{$rehearsal->id}")->assertNotFound();

    $component = Livewire::test('pages::admin.event', ['event' => $party->id])->set('closing', true);
    $party->update(['group_id' => $choir->id]);
    $component->call('save')->assertNotFound();

    expect($party->fresh()->closing)->toBeFalse();
});

test('users only synchronise calendars of their groups', function () {
    actingAsMember('bar');
    $choir = Group::factory()->create(['name' => 'Chor', 'caldav_url' => 'https://cloud.example.org/cal/']);

    Livewire::test('pages::admin.dashboard')
        ->assertDontSee('Chor')
        ->call('syncAll')
        ->assertForbidden();

    Livewire::test('pages::admin.dashboard')->call('syncGroup', $choir->id)->assertNotFound();
});

test('admins link groups with OIDC groups', function () {
    actingAsMember('kalender-admins');
    $group = Group::factory()->create();

    Livewire::test('pages::admin.groups')
        ->call('edit', $group->id)
        ->set('oidc_groups', 'bar, technik')
        ->call('save')
        ->assertHasNoErrors();

    expect($group->fresh()->oidc_groups)->toBe(['bar', 'technik'])
        ->and($group->fresh()->toArray())->not->toHaveKey('oidc_groups');
});
