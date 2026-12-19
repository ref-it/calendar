<?php

use App\Services\RecurrenceDescriber;
use Carbon\CarbonImmutable;

// Dienstag, 22. Dezember 2026
function describeRule(string $rule, string $start = '2026-12-22 19:00'): ?string
{
    return (new RecurrenceDescriber)->describe($rule, CarbonImmutable::parse($start, 'Europe/Berlin'));
}

test('recurrence rules are described in German', function (string $rule, ?string $expected) {
    expect(describeRule($rule))->toBe($expected);
})->with([
    'wöchentlich, Tag aus dem Beginn' => ['FREQ=WEEKLY', 'Jede Woche Dienstag'],
    'wöchentlich, mehrere Tage' => ['FREQ=WEEKLY;BYDAY=TH,MO,WE', 'Jede Woche Montag, Mittwoch und Donnerstag'],
    'zweiwöchentlich' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=TU', 'Alle 2 Wochen Dienstag'],
    'werktags' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', 'Montag bis Freitag'],
    'täglich' => ['FREQ=DAILY', 'Jeden Tag'],
    'alle 3 Tage' => ['FREQ=DAILY;INTERVAL=3', 'Alle 3 Tage'],
    'täglich an Wochentagen' => ['FREQ=DAILY;BYDAY=SA,SU', 'Jede Woche Samstag und Sonntag'],
    'monatlich am Tag des Beginns' => ['FREQ=MONTHLY', 'Jeden Monat am 22.'],
    'monatlich am 1.' => ['FREQ=MONTHLY;BYMONTHDAY=1', 'Jeden Monat am 1.'],
    'monatlich am letzten Tag' => ['FREQ=MONTHLY;BYMONTHDAY=-1', 'Jeden Monat am letzten Tag'],
    'erster Dienstag' => ['FREQ=MONTHLY;BYDAY=1TU', 'Jeden 1. Dienstag im Monat'],
    'letzter Freitag' => ['FREQ=MONTHLY;BYDAY=-1FR', 'Jeden letzten Freitag im Monat'],
    'BYSETPOS' => ['FREQ=MONTHLY;BYDAY=TH;BYSETPOS=3', 'Jeden 3. Donnerstag im Monat'],
    'alle 2 Monate' => ['FREQ=MONTHLY;INTERVAL=2;BYDAY=2WE', 'Alle 2 Monate am 2. Mittwoch'],
    'jährlich' => ['FREQ=YEARLY', 'Jedes Jahr am 22. Dezember'],
    'mit Ende' => ['FREQ=WEEKLY;UNTIL=20270330T170000Z', 'Jede Woche Dienstag, bis 30.03.2027'],
    'Ende als Datum' => ['FREQ=WEEKLY;UNTIL=20270330', 'Jede Woche Dienstag, bis 30.03.2027'],
    'stündlich' => ['FREQ=HOURLY', null],
    'mit BYHOUR' => ['FREQ=DAILY;BYHOUR=9,17', null],
    'mehrere Wochentage im Monat' => ['FREQ=MONTHLY;BYDAY=MO,TU', null],
    'unbekannt' => ['GARBAGE', null],
]);
