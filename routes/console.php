<?php

use App\Models\NewsletterSubscriber;
use App\Models\OidcSession;
use Illuminate\Support\Facades\Schedule;

Schedule::command('calendar:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('monitors:weather')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('monitors:canteens')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('monitors:warnings')->everyFiveMinutes()->withoutOverlapping();

// Zuordnungen zu abgelaufenen Sitzungen entfernen (Back-Channel-Logout)
Schedule::call(fn () => OidcSession::prune())
    ->daily()
    ->name('oidc-sessions:prune');

// Wiederholte Läufe erreichen nur, wer die Ausgabe noch nicht bekommen hat
Schedule::command('newsletter:send')
    ->sundays()
    ->everyFifteenMinutes()
    ->between('17:00', '20:00')
    ->when(fn () => (bool) config('calendar.newsletter.enabled'))
    ->withoutOverlapping();

Schedule::call(fn () => NewsletterSubscriber::prune())
    ->daily()
    ->name('newsletter-subscribers:prune');
