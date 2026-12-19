<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/**
 * Beschreibt eine Wiederholungsregel (RRULE) auf Deutsch, z. B. „Jede Woche
 * Dienstag“ oder „Jeden 1. Montag im Monat“. Regeln, die sich nicht sicher
 * beschreiben lassen (z. B. BYHOUR, mehrere Monate), ergeben null.
 */
class RecurrenceDescriber
{
    private const WEEKDAYS = [
        'MO' => 'Montag',
        'TU' => 'Dienstag',
        'WE' => 'Mittwoch',
        'TH' => 'Donnerstag',
        'FR' => 'Freitag',
        'SA' => 'Samstag',
        'SU' => 'Sonntag',
    ];

    private const MONTHS = [
        1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
        'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
    ];

    /** Teile, die keine Beschreibung zulassen. */
    private const UNSUPPORTED = ['BYSECOND', 'BYMINUTE', 'BYHOUR', 'BYYEARDAY', 'BYWEEKNO'];

    /**
     * @param  string  $rrule  Wert der RRULE, z. B. "FREQ=WEEKLY;BYDAY=TU"
     * @param  CarbonImmutable  $start  Beginn des ersten Termins (ergibt Wochentag/Tag, wenn die Regel keinen nennt)
     */
    public function describe(string $rrule, CarbonImmutable $start): ?string
    {
        $parts = $this->parse($rrule);
        $freq = $parts['FREQ'] ?? null;
        $interval = max(1, (int) ($parts['INTERVAL'] ?? 1));

        if ($freq === null || array_intersect_key($parts, array_flip(self::UNSUPPORTED)) !== []) {
            return null;
        }

        $text = match ($freq) {
            'DAILY' => $this->daily($parts, $interval),
            'WEEKLY' => $this->weekly($parts, $interval, $start),
            'MONTHLY' => $this->monthly($parts, $interval, $start),
            'YEARLY' => $this->yearly($parts, $interval, $start),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        if (isset($parts['UNTIL']) && $until = $this->until($parts['UNTIL'], $start->getTimezone())) {
            $text .= ', bis '.$until->format('d.m.Y');
        }

        return $text;
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function daily(array $parts, int $interval): ?string
    {
        if (isset($parts['BYDAY'])) {
            // FREQ=DAILY;BYDAY=MO,TU,… entspricht einer wöchentlichen Regel
            return $interval === 1 ? $this->weekdayList($parts['BYDAY'], 'Jede Woche') : null;
        }

        if (isset($parts['BYMONTHDAY']) || isset($parts['BYMONTH']) || isset($parts['BYSETPOS'])) {
            return null;
        }

        return $interval === 1 ? 'Jeden Tag' : "Alle {$interval} Tage";
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function weekly(array $parts, int $interval, CarbonImmutable $start): ?string
    {
        if (isset($parts['BYMONTHDAY']) || isset($parts['BYMONTH']) || isset($parts['BYSETPOS'])) {
            return null;
        }

        $prefix = $interval === 1 ? 'Jede Woche' : "Alle {$interval} Wochen";

        return $this->weekdayList($parts['BYDAY'] ?? $this->weekdayCode($start), $prefix);
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function monthly(array $parts, int $interval, CarbonImmutable $start): ?string
    {
        if (isset($parts['BYMONTH'])) {
            return null;
        }

        $every = $interval === 1 ? 'Jeden Monat' : "Alle {$interval} Monate";

        // n-ter Wochentag: BYDAY=1TU / -1FR oder BYDAY=TU;BYSETPOS=1
        if (isset($parts['BYDAY'])) {
            $days = explode(',', $parts['BYDAY']);
            if (count($days) !== 1 || ! preg_match('/^([+-]?\d)?(MO|TU|WE|TH|FR|SA|SU)$/', $days[0], $m)) {
                return null;
            }

            $position = $m[1] !== '' ? (int) $m[1] : (int) ($parts['BYSETPOS'] ?? 0);
            $ordinal = $this->ordinal($position);
            if ($ordinal === null) {
                return null;
            }

            $day = self::WEEKDAYS[$m[2]];

            return $interval === 1
                ? "Jeden {$ordinal} {$day} im Monat"
                : "{$every} am {$ordinal} {$day}";
        }

        $monthDay = $parts['BYMONTHDAY'] ?? (string) $start->day;
        if (! preg_match('/^-?\d{1,2}$/', $monthDay)) {
            return null;
        }

        $day = (int) $monthDay === -1 ? 'letzten Tag' : ((int) $monthDay > 0 ? ((int) $monthDay).'.' : null);

        return $day === null ? null : "{$every} am {$day}";
    }

    /**
     * @param  array<string, string>  $parts
     */
    private function yearly(array $parts, int $interval, CarbonImmutable $start): ?string
    {
        if (isset($parts['BYDAY']) || isset($parts['BYSETPOS'])) {
            return null;
        }

        $month = (int) ($parts['BYMONTH'] ?? $start->month);
        $day = (int) ($parts['BYMONTHDAY'] ?? $start->day);

        if (! isset(self::MONTHS[$month]) || $day < 1 || $day > 31) {
            return null;
        }

        $every = $interval === 1 ? 'Jedes Jahr' : "Alle {$interval} Jahre";

        return "{$every} am {$day}. ".self::MONTHS[$month];
    }

    private function weekdayList(string $byDay, string $prefix): ?string
    {
        $names = [];
        foreach (explode(',', $byDay) as $code) {
            if (! isset(self::WEEKDAYS[$code])) {
                return null; // z. B. "1MO" in einer wöchentlichen Regel
            }
            $names[$code] = self::WEEKDAYS[$code];
        }

        // in der Reihenfolge der Woche
        $names = array_values(array_intersect_key(self::WEEKDAYS, $names));

        if ($names === array_slice(array_values(self::WEEKDAYS), 0, 5)) {
            return $prefix === 'Jede Woche' ? 'Montag bis Freitag' : "{$prefix} Montag bis Freitag";
        }

        if (count($names) === 7) {
            return $prefix === 'Jede Woche' ? 'Jeden Tag' : "{$prefix} jeden Tag";
        }

        $last = array_pop($names);

        return $prefix.' '.($names ? implode(', ', $names).' und ' : '').$last;
    }

    private function ordinal(int $position): ?string
    {
        return match (true) {
            $position === -1 => 'letzten',
            $position === -2 => 'vorletzten',
            $position >= 1 && $position <= 5 => $position.'.',
            default => null,
        };
    }

    private function weekdayCode(CarbonImmutable $date): string
    {
        return array_keys(self::WEEKDAYS)[$date->dayOfWeekIso - 1];
    }

    private function until(string $value, DateTimeZone $tz): ?CarbonImmutable
    {
        try {
            $until = preg_match('/^\d{8}$/', $value)
                ? CarbonImmutable::createFromFormat('Ymd', $value, $tz)
                : CarbonImmutable::parse($value)->setTimezone($tz);
        } catch (Throwable) {
            return null;
        }

        return $until ?: null;
    }

    /**
     * @return array<string, string>
     */
    private function parse(string $rrule): array
    {
        $parts = [];
        foreach (explode(';', strtoupper(trim($rrule))) as $part) {
            if (str_contains($part, '=')) {
                [$key, $value] = explode('=', $part, 2);
                $parts[trim($key)] = trim($value);
            }
        }

        return $parts;
    }
}
