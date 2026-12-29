<?php

use App\Models\Group;
use App\Models\Tag;
use Livewire\Livewire;

beforeEach(fn () => actingAsAdmin());

test('tags can be hidden from the filter', function () {
    $tag = Tag::create(['name' => 'Intern', 'slug' => 'intern']);

    Livewire::test('pages::admin.tags')->call('toggle', $tag->id);
    expect($tag->fresh()->is_visible)->toBeFalse();

    Livewire::test('pages::admin.tags')->call('toggle', $tag->id);
    expect($tag->fresh()->is_visible)->toBeTrue();
});

test('unused tags can be removed', function () {
    $used = Tag::create(['name' => 'Genutzt', 'slug' => 'genutzt']);
    Tag::create(['name' => 'Ungenutzt', 'slug' => 'ungenutzt']);
    Group::factory()->create()->events()->create(['uid' => 'a', 'instance_key' => 'a', 'title' => 'X', 'starts_at' => now()])->tags()->attach($used);

    Livewire::test('pages::admin.tags')->call('deleteUnused');

    expect(Tag::pluck('slug')->all())->toBe(['genutzt']);
});

test('the embed generator builds url and snippet', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);

    $component = Livewire::test('pages::admin.embed')
        ->assertSet('view', 'listUpcoming')
        ->set('groups', ['chor'])
        ->set('view', 'listMonth')
        ->set('filter', true)
        ->set('header', false)
        ->set('height', 900);

    expect($component->instance()->url())
        ->toBe(url('/embed').'?groups[0]=chor&view=listMonth&filter=1&header=0')
        ->and($component->instance()->snippet())
        ->toContain('data-calendar-embed')
        ->toContain('height:900px')
        ->toContain(asset('embed.js'));
});

test('selected entries of the embed generator can be removed', function () {
    Group::factory()->create(['name' => 'Chor', 'slug' => 'chor']);
    Group::factory()->create(['name' => 'Sport', 'slug' => 'sport']);

    Livewire::test('pages::admin.embed')
        ->assertSee('Alle öffentlichen Gruppen')
        ->set('groups', ['chor', 'sport'])
        ->assertSee('2 ausgewählt')
        ->call('removeFilter', 'groups', 'chor')
        ->assertSet('groups', ['sport'])
        ->assertSee('1 ausgewählt')
        ->call('removeFilter', 'groups', 'sport')
        ->assertSee('Alle öffentlichen Gruppen');
});
