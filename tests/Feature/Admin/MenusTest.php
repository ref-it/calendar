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
    Livewire::test('pages::admin.menu')
        ->set('name', 'Cocktails')
        ->set('icon', 'fa-solid fa-martini-glass')
        ->set('products.0', ['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']], 'special' => true, 'disabled' => false])
        ->call('addProduct')
        ->set('products.1', ['name' => 'Cuba Libre', 'sizes' => [['size' => '0,3 l', 'price' => '5,50'], ['size' => '0,5 l', 'price' => '8,00']], 'special' => false, 'disabled' => false])
        ->call('addProduct')
        ->set('products.2', ['name' => 'Alt', 'sizes' => [['size' => '', 'price' => '1']], 'special' => false, 'disabled' => true])
        ->call('reorderProduct', 1, 0)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect('/admin/menus/'.Menu::sole()->id);

    $menu = Menu::sole();
    expect($menu->icon)->toBe('martini-glass')
        ->and($menu->currency)->toBe('€')
        ->and($menu->products)->toBe([
            ['name' => 'Cuba Libre', 'sizes' => [['size' => '0,3 l', 'price' => '5,50'], ['size' => '0,5 l', 'price' => '8,00']]],
            ['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']], 'special' => true],
            ['name' => 'Alt', 'sizes' => [['price' => '1']], 'disabled' => true],
        ])
        ->and(array_column($menu->visibleProducts(), 'name'))->toBe(['Cuba Libre', 'Mojito']);

    Livewire::test('pages::admin.menu', ['menu' => $menu->id])
        ->assertSet('products.1.special', true)
        ->call('removeProduct', 2)
        ->call('save')
        ->assertHasNoErrors();

    expect($menu->fresh()->products)->toHaveCount(2);
});

test('products can be sorted, highlighted and hidden', function () {
    $menu = Menu::create(['name' => 'Cocktails', 'products' => [
        ['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']]],
        ['name' => 'Cuba Libre', 'sizes' => [['price' => '5,50']]],
        ['name' => 'Wasser', 'sizes' => [['size' => '0,5 l', 'price' => '1']]],
    ]]);

    Livewire::test('pages::admin.menu', ['menu' => $menu->id])
        ->call('reorderProduct', 2, 0)
        ->call('toggleProduct', 0, 'special')
        ->call('toggleProduct', 2, 'disabled')
        ->call('toggleProduct', 1, 'name')
        ->call('toggleProduct', 9, 'special')
        ->call('reorderProduct', 9, 0)
        ->call('save')
        ->assertHasNoErrors()
        ->call('addProduct')
        ->assertSet('products.3.sizes.0.size', '')
        ->call('reorderProduct', 0, 3)
        ->call('addProduct')
        ->assertSet('products.4.sizes.0.size', '0,5 l');

    expect($menu->fresh()->products)->toBe([
        ['name' => 'Wasser', 'sizes' => [['size' => '0,5 l', 'price' => '1']], 'special' => true],
        ['name' => 'Mojito', 'sizes' => [['size' => '0,3 l', 'price' => '6,50']]],
        ['name' => 'Cuba Libre', 'sizes' => [['price' => '5,50']], 'disabled' => true],
    ]);
});

test('products have any number of sizes', function () {
    $menu = Menu::create(['name' => 'Bier', 'products' => [
        ['name' => 'Pils', 'sizes' => [['size' => '0,3 l', 'price' => '2'], ['size' => '0,5 l', 'price' => '3']]],
        ['name' => 'Radler', 'sizes' => [['size' => '0,3 l', 'price' => '2']]],
    ]]);

    Livewire::test('pages::admin.menu', ['menu' => $menu->id])
        ->call('addSize', 1)
        ->set('products.1.sizes.1.size', '0,5 l')
        ->call('addSize', 1)
        ->set('products.1.sizes.2', ['size' => '1 l', 'price' => '6'])
        ->call('addProduct')
        ->assertSet('products.2.sizes', [['size' => '0,3 l', 'price' => ''], ['size' => '0,5 l', 'price' => ''], ['size' => '1 l', 'price' => '']])
        ->call('removeProduct', 2)
        ->call('save')
        ->assertHasErrors(['products.1.sizes.1.price'])
        ->set('products.1.sizes.1.price', '3')
        ->call('removeSize', 0, 1)
        ->call('removeSize', 0, 0)
        ->call('removeSize', 9, 0)
        ->call('addSize', 9)
        ->call('save')
        ->assertHasNoErrors();

    expect($menu->fresh()->products)->toBe([
        ['name' => 'Pils', 'sizes' => [['size' => '0,3 l', 'price' => '2']]],
        ['name' => 'Radler', 'sizes' => [['size' => '0,3 l', 'price' => '2'], ['size' => '0,5 l', 'price' => '3'], ['size' => '1 l', 'price' => '6']]],
    ]);
});

test('existing products are converted to a list of sizes', function () {
    $menu = Menu::create(['name' => 'Bier', 'products' => [
        ['name' => 'Pils', 'size' => '0,3 l', 'price' => '2', 'size2' => '0,5 l', 'price2' => '3', 'special' => true],
        ['name' => 'Wasser', 'price' => '1', 'disabled' => true],
    ]]);
    $migration = require database_path('migrations/2026_12_29_110000_allow_any_number_of_menu_sizes.php');

    $migration->up();
    $migration->up();

    expect($menu->fresh()->products)->toBe([
        ['name' => 'Pils', 'sizes' => [['size' => '0,3 l', 'price' => '2'], ['size' => '0,5 l', 'price' => '3']], 'special' => true],
        ['name' => 'Wasser', 'sizes' => [['price' => '1']], 'disabled' => true],
    ]);
});

test('menus need a name and priced products', function () {
    Livewire::test('pages::admin.menu')
        ->set('icon', 'Kein Icon!')
        ->set('products.0.name', 'Mojito')
        ->call('addSize', 0)
        ->set('products.0.sizes.1.size', '0,5 l')
        ->call('save')
        ->assertHasErrors(['name', 'icon', 'products.0.sizes.0.price', 'products.0.sizes.1.price']);

    Livewire::test('pages::admin.menu')
        ->set('name', 'Leer')
        ->call('removeProduct', 0)
        ->call('save')
        ->assertHasErrors(['products']);
});

test('one menu can be used for several events', function () {
    Event::fake([MonitorUpdated::class]);
    $menu = Menu::create(['name' => 'Cocktails', 'products' => [['name' => 'Mojito', 'sizes' => [['price' => '6,50']]]]]);
    $first = barEvent($this->group, 'Cocktailabend', '2027-03-05 20:00', '2027-03-06 02:00');
    $second = barEvent($this->group, 'Kneipenabend', '2027-03-12 20:00', '2027-03-13 01:00');
    Monitor::create(['name' => 'Bar', 'slides' => ['menus']]);

    foreach ([$first, $second] as $event) {
        Livewire::test('pages::admin.event', ['event' => $event->id])
            ->set('menuIds', [(string) $menu->id])
            ->call('save');
    }

    expect($menu->events()->pluck('title')->all())->toEqualCanonicalizing(['Cocktailabend', 'Kneipenabend']);
    Event::assertDispatched(MonitorUpdated::class);

    Livewire::test('pages::admin.event', ['event' => $first->id])
        ->assertSet('menuIds', [(string) $menu->id])
        ->set('menuIds', [])
        ->call('save');

    expect($menu->events()->pluck('title')->all())->toBe(['Kneipenabend']);
});

test('deleting a menu removes it from events', function () {
    $menu = Menu::create(['name' => 'Cocktails', 'products' => [['name' => 'Mojito', 'sizes' => [['price' => '6,50']]]]]);
    $event = barEvent($this->group, 'Cocktailabend', '2027-03-05 20:00', '2027-03-06 02:00');
    $event->menus()->attach($menu);

    Livewire::test('pages::admin.menus')->call('delete', $menu->id);

    expect(Menu::count())->toBe(0)->and($event->menus()->count())->toBe(0);
});

test('menus have a limited number of well-formed products', function () {
    $product = ['name' => 'Wasser', 'sizes' => [['size' => '', 'price' => '1']], 'special' => false, 'disabled' => false];

    Livewire::test('pages::admin.menu')
        ->set('name', 'Zu lang')
        ->set('products', array_fill(0, 101, $product))
        ->call('save')
        ->assertHasErrors(['products']);

    Livewire::test('pages::admin.menu')
        ->set('name', 'Fremde Felder')
        ->set('products', [['name' => 'Wasser', 'sizes' => [['price' => '1']], 'extra' => 'x']])
        ->call('save')
        ->assertHasErrors(['products.0']);

    Livewire::test('pages::admin.menu')
        ->set('name', 'Unvollständig')
        ->set('products', [['name' => 'Wasser', 'sizes' => [['price' => '1']]]])
        ->call('save')
        ->assertHasNoErrors();

    expect(Menu::sole()->products)->toBe([['name' => 'Wasser', 'sizes' => [['price' => '1']]]]);
});
