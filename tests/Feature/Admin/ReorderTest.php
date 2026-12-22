<?php

use App\Models\Group;
use App\Models\MonitorIcon;
use Livewire\Livewire;

beforeEach(function () {
    actingAsAdmin();
});

test('groups can be reordered by dragging and from the menu', function () {
    $a = Group::factory()->create(['name' => 'A', 'sort_order' => 0]);
    $b = Group::factory()->create(['name' => 'B', 'sort_order' => 1]);
    $c = Group::factory()->create(['name' => 'C', 'sort_order' => 2]);
    $names = fn () => Group::query()->ordered()->pluck('name')->all();

    $component = Livewire::test('pages::admin.groups')->call('reorder', $c->id, 0);
    expect($names())->toBe(['C', 'A', 'B']);

    $component->call('move', $c->id, 1);
    expect($names())->toBe(['A', 'C', 'B']);

    $component->call('move', $b->id, 5)->call('move', $a->id, -1);
    expect($names())->toBe(['A', 'C', 'B']);
});

test('new groups are added at the end', function () {
    Group::factory()->create(['name' => 'A', 'sort_order' => 4]);

    Livewire::test('pages::admin.groups')
        ->call('create')
        ->set('name', 'Neu')
        ->call('save')
        ->assertHasNoErrors();

    expect(Group::where('name', 'Neu')->value('sort_order'))->toBe(5);
});

test('icon rules can be reordered and the first match wins', function () {
    MonitorIcon::query()->delete();
    $music = MonitorIcon::create(['keywords' => 'Konzert', 'icon' => 'music', 'sort_order' => 0]);
    $party = MonitorIcon::create(['keywords' => 'Party', 'icon' => 'champagne-glasses', 'sort_order' => 1]);
    $match = fn () => MonitorIcon::match(MonitorIcon::query()->ordered()->get(), ['Konzert mit Party']);

    expect($match())->toBe('music');

    Livewire::test('pages::admin.monitor-icons')->call('reorder', $party->id, 0);

    expect($match())->toBe('champagne-glasses')
        ->and($music->fresh()->sort_order)->toBe(1);
});

test('icon rules can be created and are appended', function () {
    Livewire::test('pages::admin.monitor-icons')
        ->call('create')
        ->set('keywords', ' Lesung,  Buch ,')
        ->set('icon', 'fa-solid fa-book')
        ->call('save')
        ->assertHasNoErrors();

    $rule = MonitorIcon::query()->ordered()->get()->last();
    expect($rule->keywords)->toBe('Lesung, Buch')
        ->and($rule->icon)->toBe('book');
});
