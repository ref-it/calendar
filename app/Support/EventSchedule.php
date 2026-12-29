<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Carbon;

/**
 * Rechnet Uhrzeiten innerhalb einer Veranstaltung in Zeitpunkte um, damit nur
 * bei mehrtägigen Veranstaltungen ein Tag gewählt werden muss: 01:00 Uhr meint
 * bei einer Party ab 21:00 Uhr den nächsten Tag.
 */
class EventSchedule
{
    public function __construct(private readonly Event $event) {}

    /**
     * Wählbare Tage (Y-m-d), bei Veranstaltungen bis 24 Stunden nur der erste.
     *
     * @return list<string>
     */
    public function days(): array
    {
        $day = $this->event->starts_at->copy()->startOfDay();
        $days = [$day->toDateString()];

        if ($this->isMultiDay()) {
            while (($day = $day->copy()->addDay())->lessThan($this->event->ends_at)) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    public function at(string $day, string $time): Carbon
    {
        $start = $this->event->starts_at;
        $date = Carbon::parse("{$day} {$time}");

        if ($this->isMultiDay() || $day !== $start->toDateString() || $date->greaterThanOrEqualTo($start)) {
            return $date;
        }

        $next = $date->copy()->addDay();
        $duringEvent = $this->event->ends_at !== null && $next->lessThanOrEqualTo($this->event->ends_at);

        return $duringEvent || ($time < '06:00' && $start->hour >= 12) ? $next : $date;
    }

    /** Tag, unter dem ein Zeitpunkt in at() angegeben wird */
    public function dayOf(Carbon $date): string
    {
        foreach ($this->days() as $day) {
            if ($this->at($day, $date->format('H:i'))->equalTo($date)) {
                return $day;
            }
        }

        return $date->toDateString();
    }

    private function isMultiDay(): bool
    {
        return $this->event->ends_at !== null && $this->event->ends_at->greaterThan($this->event->starts_at->copy()->addDay());
    }
}
