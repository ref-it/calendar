<?php

use App\Events\MonitorUpdated;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Monitor;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
    $this->travelTo('2027-03-01 12:00:00');
    $this->group = Group::factory()->create();
});

function barEvent(Group $group, string $title, string $start, ?string $end): App\Models\Event
{
    return $group->events()->create(['uid' => $title, 'instance_key' => sha1($title), 'title' => $title, 'starts_at' => $start, 'ends_at' => $end]);
}

test('menus can be created with products', function () {
    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('name', 'Cocktails')
        ->set('icon', 'fa-solid fa-martini-glass')
        ->set('products.0', ['name' => 'Mojito', 'size' => '0,3 l', 'price' => '6,50', 'size2' => '', 'price2' => '', 'special' => true, 'disabled' => false])
        ->call('addProduct')
        ->set('products.1', ['name' => 'Cuba Libre', 'size' => '0,3 l', 'price' => '5,50', 'size2' => '0,5 l', 'price2' => '8,00', 'special' => false, 'disabled' => false])
        ->call('addProduct')
        ->set('products.2', ['name' => 'Alt', 'size' => '', 'price' => '1', 'size2' => '', 'price2' => '', 'special' => false, 'disabled' => true])
        ->call('moveProduct', 1, -1)
        ->call('save')
        ->assertHasNoErrors();

    $menu = Menu::sole();
    expect($menu->icon)->toBe('martini-glass')
        ->and($menu->currency)->toBe('€')
        ->and($menu->products)->toBe([
            ['name' => 'Cuba Libre', 'size' => '0,3 l', 'price' => '5,50', 'size2' => '0,5 l', 'price2' => '8,00'],
            ['name' => 'Mojito', 'size' => '0,3 l', 'price' => '6,50', 'special' => true],
            ['name' => 'Alt', 'price' => '1', 'disabled' => true],
        ])
        ->and(array_column($menu->visibleProducts(), 'name'))->toBe(['Cuba Libre', 'Mojito']);

    Livewire::test('pages::admin.menus')
        ->call('edit', $menu->id)
        ->assertSet('products.1.special', true)
        ->call('removeProduct', 2)
        ->call('save')
        ->assertHasNoErrors();

    expect($menu->fresh()->products)->toHaveCount(2);
});

test('menus need a name and priced products', function () {
    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('icon', 'Kein Icon!')
        ->set('products.0.name', 'Mojito')
        ->set('products.0.size2', '0,5 l')
        ->call('save')
        ->assertHasErrors(['name', 'icon', 'products.0.price', 'products.0.price2']);

    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('name', 'Leer')
        ->call('removeProduct', 0)
        ->call('save')
        ->assertHasErrors(['products']);
});

test('one menu can be used for several events', function () {
    Event::fake([MonitorUpdated::class]);
    $menu = Menu::create(['name' => 'Cocktails', 'products' => [['name' => 'Mojito', 'price' => '6,50']]]);
    $first = barEvent($this->group, 'Cocktailabend', '2027-03-05 20:00', '2027-03-06 02:00');
    $second = barEvent($this->group, 'Kneipenabend', '2027-03-12 20:00', '2027-03-13 01:00');
    Monitor::create(['name' => 'Bar', 'slides' => ['menus']]);

    foreach ([$first, $second] as $event) {
        Livewire::test('pages::admin.events')
            ->call('manageHappyHours', $event->id)
            ->set('menuIds', [(string) $menu->id]);
    }

    expect($menu->events()->pluck('title')->all())->toEqualCanonicalizing(['Cocktailabend', 'Kneipenabend']);
    Event::assertDispatched(MonitorUpdated::class);

    Livewire::test('pages::admin.events')
        ->call('manageHappyHours', $first->id)
        ->assertSet('menuIds', [(string) $menu->id])
        ->set('menuIds', []);

    expect($menu->events()->pluck('title')->all())->toBe(['Kneipenabend']);
});

test('deleting a menu removes it from events', function () {
    $menu = Menu::create(['name' => 'Cocktails', 'products' => [['name' => 'Mojito', 'price' => '6,50']]]);
    $event = barEvent($this->group, 'Cocktailabend', '2027-03-05 20:00', '2027-03-06 02:00');
    $event->menus()->attach($menu);

    Livewire::test('pages::admin.menus')->call('delete', $menu->id);

    expect(Menu::count())->toBe(0)->and($event->menus()->count())->toBe(0);
});

test('menus have a limited number of well-formed products', function () {
    $product = ['name' => 'Wasser', 'size' => '', 'price' => '1', 'size2' => '', 'price2' => '', 'special' => false, 'disabled' => false];

    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('name', 'Zu lang')
        ->set('products', array_fill(0, 101, $product))
        ->call('save')
        ->assertHasErrors(['products']);

    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('name', 'Fremde Felder')
        ->set('products', [['name' => 'Wasser', 'price' => '1', 'extra' => 'x']])
        ->call('save')
        ->assertHasErrors(['products.0']);

    Livewire::test('pages::admin.menus')
        ->call('create')
        ->set('name', 'Unvollständig')
        ->set('products', [['name' => 'Wasser', 'price' => '1']])
        ->call('save')
        ->assertHasNoErrors();

    expect(Menu::sole()->products)->toBe([['name' => 'Wasser', 'price' => '1']]);
});
