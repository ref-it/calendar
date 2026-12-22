<?php

use App\Models\OidcSession;
use Illuminate\Support\Facades\Schedule;

Schedule::command('calendar:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::command('monitors:weather')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('monitors:canteens')->hourly()->withoutOverlapping();
Schedule::command('monitors:warnings')->everyFiveMinutes()->withoutOverlapping();

// Zuordnungen zu abgelaufenen Sitzungen entfernen (Back-Channel-Logout)
Schedule::call(fn () => OidcSession::prune())
    ->daily()
    ->name('oidc-sessions:prune');
