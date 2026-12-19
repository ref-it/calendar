<?php

use App\Models\OidcSession;
use Illuminate\Support\Facades\Schedule;

Schedule::command('calendar:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Zuordnungen zu abgelaufenen Sitzungen entfernen (Back-Channel-Logout)
Schedule::call(fn () => OidcSession::prune())
    ->daily()
    ->name('oidc-sessions:prune');
