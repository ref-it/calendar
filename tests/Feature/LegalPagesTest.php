<?php

use App\Models\LegalText;
use Livewire\Livewire;

test('legal texts are rendered from markdown without raw html', function () {
    LegalText::create(['type' => 'imprint', 'content' => "## Anbieter\n\nVerein e. V.\n\n<script>alert(1)</script>\n\n[Link](javascript:alert(1))"]);

    $this->get('/imprint')
        ->assertOk()
        ->assertSee('<h2>Anbieter</h2>', false)
        ->assertSee('Verein e. V.')
        ->assertDontSee('<script>alert(1)', false)
        ->assertSee('&lt;script&gt;alert(1)', false)
        ->assertDontSee('javascript:', false);
});

test('legal pages without text are not found', function () {
    LegalText::create(['type' => 'privacy', 'content' => null]);

    $this->get('/privacy')->assertNotFound();
    $this->get('/accessibility')->assertNotFound();
});

test('the info menu links to the pages with a text', function () {
    LegalText::create(['type' => 'imprint', 'content' => 'Impressum']);
    LegalText::create(['type' => 'privacy', 'content' => 'Datenschutz']);

    $this->get('/groups')
        ->assertOk()
        ->assertSee(['Impressum', 'Datenschutzerklärung'])
        ->assertSee(route('legal', 'imprint'), false)
        ->assertSee(route('legal', 'privacy'), false)
        ->assertDontSee('Erklärung zur Barrierefreiheit');
});

test('without legal links there is no info menu', function () {
    $this->get('/groups')
        ->assertOk()
        ->assertDontSee('aria-label="Info"', false);
});

test('legal texts can be edited in the backend', function () {
    actingAsAdmin();

    $this->get('/admin/legal')->assertOk()->assertSee('Rechtliches');

    Livewire::test('pages::admin.legal')
        ->set('texts.imprint', "  # Impressum\n\nVerein e. V.  ")
        ->set('texts.privacy', '   ')
        ->call('save')
        ->assertHasNoErrors();

    expect(LegalText::where('type', 'imprint')->value('content'))->toBe("# Impressum\n\nVerein e. V.")
        ->and(LegalText::where('type', 'privacy')->value('content'))->toBeNull();
});

test('the backend shows the legal pages in an info dropdown', function () {
    actingAsAdmin();
    LegalText::create(['type' => 'imprint', 'content' => 'Impressum']);

    $this->get('/admin')
        ->assertOk()
        ->assertSee('aria-label="Info"', false)
        ->assertSee(route('legal', 'imprint'), false);
});
