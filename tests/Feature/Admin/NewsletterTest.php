<?php

use App\Models\NewsletterSubscriber;
use Livewire\Livewire;

beforeEach(fn () => actingAsAdmin());

test('addresses can be added without unsubscribing', function () {
    NewsletterSubscriber::create(['email' => 'offen@example.org']);

    Livewire::test('pages::admin.newsletter')
        ->call('create')
        ->set('email', 'Verteiler@Example.org')->set('canUnsubscribe', false)->call('save')
        ->assertHasNoErrors()->assertSee('verteiler@example.org')
        ->set('email', 'verteiler@example.org')->call('save')->assertHasErrors('email')
        ->call('create')->assertSet('canUnsubscribe', true)
        ->set('email', 'offen@example.org')->call('save')->assertHasNoErrors();

    $list = NewsletterSubscriber::where('email', 'verteiler@example.org')->sole();
    expect($list->can_unsubscribe)->toBeFalse()
        ->and($list->confirmed_at)->not->toBeNull()
        ->and(NewsletterSubscriber::confirmed()->count())->toBe(2);
});

test('unsubscribing can be switched per address', function () {
    $a = NewsletterSubscriber::create(['email' => 'a@example.org', 'confirmed_at' => now()]);
    $b = NewsletterSubscriber::create(['email' => 'b@example.org', 'confirmed_at' => now()]);

    $page = Livewire::test('pages::admin.newsletter')->call('toggleUnsubscribe', $a->id);
    expect($a->fresh()->can_unsubscribe)->toBeFalse()->and($b->fresh()->can_unsubscribe)->toBeTrue();

    $page->call('toggleUnsubscribe', $a->id);
    expect($a->fresh()->can_unsubscribe)->toBeTrue();
});

test('addresses can be searched and deleted', function () {
    $a = NewsletterSubscriber::create(['email' => 'anna@example.org']);
    NewsletterSubscriber::create(['email' => 'ben@example.org']);

    Livewire::test('pages::admin.newsletter')
        ->set('search', 'ANNA')->assertSee('anna@example.org')->assertDontSee('ben@example.org')
        ->call('delete', $a->id);

    expect(NewsletterSubscriber::pluck('email')->all())->toBe(['ben@example.org']);
});

test('the page says when the public signup is switched off', function () {
    config(['calendar.newsletter.enabled' => true]);
    Livewire::test('pages::admin.newsletter')->assertDontSee('NEWSLETTER_SIGNUP');

    config(['calendar.newsletter.signup' => false]);
    Livewire::test('pages::admin.newsletter')->assertSee('Die öffentliche Anmeldung ist ausgeschaltet');
});
