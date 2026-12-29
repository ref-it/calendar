<?php

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;
use App\Mail\NewsletterConfirmation;
use App\Mail\WeeklyNewsletter;
use App\Models\Event;
use App\Models\Group;
use App\Models\NewsletterSubscriber;
use App\Support\Captcha;
use App\Support\NewsletterIssue;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    config(['calendar.newsletter.enabled' => true, 'app.url' => 'https://kalender.example.org']);
    $this->travelTo('2027-01-03 17:00:00');
    Mail::fake();
    app()->instance(Captcha::class, new Captcha(cost: 1, attempts: 4));
});

function newsletterEvent(string $title, string $start, ?string $end = null, array $attributes = [], bool $public = true): void
{
    Group::factory()->create(['name' => 'Gruppe '.$title, 'is_public' => $public])->events()->create([
        'uid' => $title, 'instance_key' => $title, 'title' => $title, 'starts_at' => $start, 'ends_at' => $end, ...$attributes,
    ]);
}

function subscriber(string $email = 'a@example.org', bool $confirmed = true): NewsletterSubscriber
{
    return NewsletterSubscriber::create(['email' => $email, 'confirmed_at' => $confirmed ? now() : null]);
}

function solveCaptcha(?Captcha $captcha = null): string
{
    $challenge = ($captcha ?? app(Captcha::class))->challenge();
    $solution = (new Altcha)->solveChallenge(new SolveChallengeOptions($challenge, new Pbkdf2));

    return (new Payload($challenge, $solution ?? throw new RuntimeException('Keine Lösung')))->toBase64();
}

function signUp(string $email, ?string $captcha = null): Testable
{
    return Livewire::test('pages::newsletter')->set('email', $email)->set('captcha', $captcha ?? solveCaptcha())->call('subscribe');
}

test('signing up sends a confirmation link to the canonical host', function () {
    $this->get('/newsletter')->assertOk()->assertSee('E-Mail-Adresse');

    signUp(' Neu@Example.org ')
        ->assertHasNoErrors()->assertSet('sent', true);

    $subscriber = NewsletterSubscriber::sole();
    expect($subscriber->email)->toBe('neu@example.org')->and($subscriber->confirmed_at)->toBeNull();

    Mail::assertSent(NewsletterConfirmation::class, function (NewsletterConfirmation $mail) use ($subscriber) {
        $url = 'https://kalender.example.org/newsletter/'.$subscriber->token;
        $mail->assertSeeInHtml($url)->assertSeeInText($url);

        return $mail->hasTo('neu@example.org');
    });
});

test('invalid addresses are rejected', function () {
    foreach (['quatsch', "a@example.org\r\nRCPT TO:<b@example.org>", '"a\r\n b"@example.org', '(x)a@example.org', 'a@[127.0.0.1]'] as $email) {
        signUp($email)->assertHasErrors('email');
    }
    Mail::assertNothingSent();
});

test('signing up is limited per address and per visitor', function () {
    foreach (range(1, 2) as $i) {
        signUp('a@example.org')->assertSet('sent', true);
    }
    Mail::assertSentCount(1);

    foreach (range(1, 3) as $i) {
        signUp("b{$i}@example.org")->assertHasNoErrors();
    }
    signUp('c@example.org')->assertHasErrors('email');
    Mail::assertSentCount(4);
});

test('opening the link changes nothing until the button is pressed', function () {
    $subscriber = subscriber(confirmed: false);

    $this->get("/newsletter/{$subscriber->token}")->assertOk()->assertSee('Anmeldung bestätigen');
    expect($subscriber->fresh()->confirmed_at)->toBeNull();

    $this->post("/newsletter/{$subscriber->token}/confirm")->assertOk()->assertSee('Abmelden');
    expect($subscriber->fresh()->confirmed_at)->not->toBeNull();

    $this->get('/newsletter/falsch')->assertNotFound();
});

test('unsubscribing deletes the address and can be repeated', function () {
    $subscriber = subscriber();
    subscriber('b@example.org');

    $this->post("/newsletter/{$subscriber->token}/unsubscribe", ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('abgemeldet');
    $this->post("/newsletter/{$subscriber->token}/unsubscribe")->assertOk();

    expect(NewsletterSubscriber::pluck('email')->all())->toBe(['b@example.org']);
});

test('an issue contains the public events of the next week', function () {
    newsletterEvent('Diese Woche', '2027-01-03 20:00', '2027-01-03 22:00');
    newsletterEvent('Laufend', '2027-01-02 00:00', '2027-01-06 00:00', ['all_day' => true]);
    newsletterEvent('Montag', '2027-01-04 00:00');
    newsletterEvent('Sonntag', '2027-01-10 23:00', '2027-01-11 01:00');
    newsletterEvent('Danach', '2027-01-11 00:00');
    newsletterEvent('Abgesagt', '2027-01-05 10:00', null, ['status' => 'CANCELLED']);
    newsletterEvent('Geheim', '2027-01-05 10:00', null, [], false);

    $issue = NewsletterIssue::nextWeek();
    $titles = array_map(fn (array $events) => array_column($events, 'title'), $issue->days());

    expect($titles)->toBe(['2027-01-04' => ['Laufend', 'Montag'], '2027-01-10' => ['Sonntag']])
        ->and($issue->title('de'))->toBe('Veranstaltungen vom 4. bis 10. Januar 2027')
        ->and($issue->title('en'))->toBe('Events from 4 to 10 January 2027')
        ->and(array_map(NewsletterIssue::time(...), $issue->events->all()))->toBe(['02.01. – 05.01.', '00:00', '23:00 – 01:00']);
});

test('events ending in the night to Monday belong to the week before', function () {
    newsletterEvent('Bis eins', '2027-01-03 20:00', '2027-01-04 01:00');
    newsletterEvent('Bis vier', '2027-01-03 20:00', '2027-01-04 04:00');
    newsletterEvent('Bis fünf', '2027-01-03 20:00', '2027-01-04 05:00');
    newsletterEvent('Nachts', '2027-01-04 01:00', '2027-01-04 03:00');
    newsletterEvent('Ganztägig', '2027-01-03 00:00', '2027-01-05 00:00', ['all_day' => true]);
    newsletterEvent('Sonntagabend', '2027-01-10 20:00', '2027-01-11 01:00');

    expect(NewsletterIssue::nextWeek()->events->pluck('title')->all())
        ->toBe(['Ganztägig', 'Bis fünf', 'Nachts', 'Sonntagabend']);
});

test('the title names month and year only once if they are the same', function (string $today, string $de, string $en) {
    $this->travelTo($today);
    $issue = NewsletterIssue::nextWeek();

    expect($issue->title('de'))->toBe($de)->and($issue->title('en'))->toBe($en);
})->with([
    ['2027-01-24 12:00', 'Veranstaltungen vom 25. bis 31. Januar 2027', 'Events from 25 to 31 January 2027'],
    ['2027-03-28 12:00', 'Veranstaltungen vom 29. März bis 4. April 2027', 'Events from 29 March to 4 April 2027'],
    ['2026-12-27 12:00', 'Veranstaltungen vom 28. Dezember 2026 bis 3. Januar 2027', 'Events from 28 December 2026 to 3 January 2027'],
]);

test('the mail escapes html and offers one click unsubscribing', function () {
    newsletterEvent('Tanz & <b>Musik</b>', '2027-01-05 19:00', null, ['location_raw' => 'Saal', 'description' => "Zeile 1\nhttps://example.org/tickets"]);
    $subscriber = subscriber();

    (new WeeklyNewsletter(NewsletterIssue::nextWeek(), $subscriber))
        ->assertSeeInHtml('Tanz &amp; &lt;b&gt;Musik&lt;/b&gt;', false)
        ->assertSeeInHtml('<a href="https://example.org/tickets"', false)
        ->assertSeeInHtml($subscriber->url())
        ->assertSeeInText('===== Dienstag, 5. Januar | Tuesday, 5 January =====')
        ->assertSeeInText('*Tanz & <b>Musik</b>*')
        ->assertSeeInText('19:00 | Saal')
        ->assertSeeInText($subscriber->url());

    expect((new WeeklyNewsletter(NewsletterIssue::nextWeek(), $subscriber))->headers()->text)->toBe([
        'List-Unsubscribe' => '<'.$subscriber->url('newsletter.unsubscribe').'>',
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    ]);
});

test('the mail starts with a preview of the events', function () {
    foreach (['A & B', 'C', 'C', 'D'] as $i => $title) {
        newsletterEvent($title, "2027-01-05 1{$i}:00", null, ['uid' => "e{$i}", 'instance_key' => "e{$i}"]);
    }
    expect(NewsletterIssue::nextWeek()->preview())->toBe('A & B, C, D');

    newsletterEvent('E', '2027-01-06 10:00');
    (new WeeklyNewsletter(NewsletterIssue::nextWeek()))
        ->assertSeeInHtml('A &amp; B, C, D und 1 weitere', false)
        ->assertSeeInHtml("Veranstaltungen vom 4. bis 10.\u{A0}Januar\u{A0}2027</h1>", false)
        ->assertSeeInHtml("Events from 4 to 10\u{A0}January\u{A0}2027", false)
        ->assertHasSubject('Veranstaltungen vom 4. bis 10. Januar 2027');
});

test('long descriptions are cut and link to the event', function () {
    newsletterEvent('Kurz', '2027-01-05 19:00', null, ['description' => str_repeat('a', 250)]);
    $short = Event::firstWhere('title', 'Kurz');
    newsletterEvent('Lang', '2027-01-05 20:00', null, ['description' => str_repeat('Musik ', 42).'Ende']);
    $long = Event::firstWhere('title', 'Lang');

    (new WeeklyNewsletter(NewsletterIssue::nextWeek()))
        ->assertSeeInHtml('Musik...')
        ->assertDontSeeInHtml('Ende')
        ->assertSeeInHtml('href="'.route('events.show', $long).'"', false)
        ->assertSeeInHtml('Mehr anzeigen / Show more <img', false)
        ->assertSeeInText('Mehr anzeigen / Show more: '.route('events.show', $long))
        ->assertDontSeeInHtml(route('events.show', $short).'"', false);
});

test('icons are embedded once per mail', function () {
    newsletterEvent('A', '2027-01-05 19:00', null, ['location_raw' => 'Saal']);
    newsletterEvent('B', '2027-01-06 19:00', null, ['location_raw' => 'Saal']);

    Mail::swap(new MailManager(app()));
    $sent = Mail::to('a@example.org')->send(new WeeklyNewsletter(NewsletterIssue::nextWeek()));
    $email = $sent?->getOriginalMessage();

    expect($email)->toBeInstanceOf(Email::class)
        ->and($email->getAttachments())->toHaveCount(3)
        ->and(substr_count((string) $email->getHtmlBody(), 'src="cid:'))->toBe(6);
});

test('each confirmed subscriber gets an issue once', function () {
    newsletterEvent('Montag', '2027-01-04 10:00');
    subscriber();
    subscriber('offen@example.org', false);

    $this->artisan('newsletter:send')->assertSuccessful();
    $this->artisan('newsletter:send')->assertSuccessful();
    Mail::assertSentCount(1);

    newsletterEvent('Woche darauf', '2027-01-12 10:00');
    $this->travel(1)->week();
    $this->artisan('newsletter:send')->assertSuccessful();
    Mail::assertSentCount(2);
});

test('nothing is sent without events or when switched off', function () {
    subscriber();
    $this->artisan('newsletter:send')->assertSuccessful();

    newsletterEvent('Montag', '2027-01-04 10:00');
    config(['calendar.newsletter.enabled' => false]);
    $this->artisan('newsletter:send')->assertSuccessful();
    $this->get('/newsletter')->assertNotFound();
    $this->get('/')->assertDontSee('Newsletter');

    Mail::assertNothingSent();
});

test('a rejected address does not stop the others, a broken connection does', function () {
    newsletterEvent('Montag', '2027-01-04 10:00');
    [$a, $b, $c] = [subscriber('a@example.org'), subscriber('b@example.org'), subscriber('c@example.org')];

    Mail::shouldReceive('to')->with('a@example.org')->andThrow(new UnexpectedResponseException('550'));
    Mail::shouldReceive('to')->with('b@example.org')->once()->andReturn(Mockery::mock(['send' => null]));
    Mail::shouldReceive('to')->with('c@example.org')->andThrow(new TransportException('Verbindung'));

    $this->artisan('newsletter:send')->assertFailed();

    expect($a->fresh()->last_issue)->toBeNull()
        ->and($b->fresh()->last_issue)->toStartWith('2027-01-04')
        ->and($c->fresh()->last_issue)->toBeNull();
});

test('unconfirmed sign-ups are deleted after a week', function () {
    subscriber('bestaetigt@example.org');
    subscriber('offen@example.org', false);

    $this->travel(8)->days();
    subscriber('neu@example.org', false);

    expect(NewsletterSubscriber::prune())->toBe(1)
        ->and(NewsletterSubscriber::pluck('email')->all())->toBe(['bestaetigt@example.org', 'neu@example.org']);
});

test('addresses without unsubscribing get no link and cannot unsubscribe', function () {
    newsletterEvent('Montag', '2027-01-04 10:00');
    $subscriber = subscriber('verteiler@example.org');
    $subscriber->update(['can_unsubscribe' => false]);

    $mail = new WeeklyNewsletter(NewsletterIssue::nextWeek(), $subscriber);
    $mail->assertDontSeeInHtml('Unsubscribe')->assertDontSeeInText('Unsubscribe')->assertDontSeeInHtml($subscriber->token);
    expect($mail->headers()->text)->toBe([]);

    $this->get("/newsletter/{$subscriber->token}")->assertOk()->assertDontSee('Abmelden');
    $this->post("/newsletter/{$subscriber->token}/unsubscribe")->assertForbidden()->assertSee('Kalenderverwaltung');
    expect($subscriber->fresh())->not->toBeNull();
});

test('signing up needs a solved captcha that works only once', function () {
    $solution = solveCaptcha();
    $forged = json_decode(base64_decode($solution), true);
    $forged['challenge']['parameters']['expiresAt'] += 1000;

    foreach (['', 'quatsch', base64_encode('{}'), base64_encode((string) json_encode($forged))] as $invalid) {
        signUp('a@example.org', $invalid)->assertHasErrors('captcha');
    }
    Mail::assertNothingSent();

    signUp('a@example.org', $solution)->assertHasNoErrors()->assertSet('captcha', '')->assertDispatched('captcha-reset');
    signUp('b@example.org', $solution)->assertHasErrors('captcha');
    Mail::assertSentCount(1);
});

test('captchas expire', function () {
    $captcha = new Captcha(cost: 1, attempts: 4, validSeconds: -1);

    expect($captcha->verify(solveCaptcha($captcha)))->toBeFalse();
});

test('the public signup can be switched off', function () {
    newsletterEvent('Montag', '2027-01-04 10:00');
    $subscriber = subscriber();
    $page = Livewire::test('pages::newsletter');
    config(['calendar.newsletter.signup' => false]);

    $this->get('/newsletter')->assertNotFound();
    $this->get('/newsletter/captcha.json')->assertNotFound();
    $this->get('/')->assertOk()->assertDontSee('Newsletter');
    $page->set('email', 'neu@example.org')->set('captcha', solveCaptcha())->call('subscribe')->assertNotFound();
    expect(NewsletterSubscriber::count())->toBe(1);

    $this->artisan('newsletter:send')->assertSuccessful();
    Mail::assertSentCount(1);
    $this->get("/newsletter/{$subscriber->token}")->assertOk()->assertSee('Abmelden');
    $this->post("/newsletter/{$subscriber->token}/unsubscribe")->assertOk();
    expect(NewsletterSubscriber::count())->toBe(0);
});

test('captcha challenges are signed and not cached', function () {
    $response = $this->get('/newsletter/captcha.json')->assertOk()
        ->assertJsonStructure(['parameters' => ['algorithm', 'nonce', 'salt', 'keyPrefix', 'expiresAt'], 'signature']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    config(['calendar.newsletter.enabled' => false]);
    $this->get('/newsletter/captcha.json')->assertNotFound();
});
