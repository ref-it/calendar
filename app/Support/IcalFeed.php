<?php

namespace App\Support;

use App\Models\Event;
use DateTimeZone;
use Sabre\VObject\Component\VCalendar;

/**
 * Termine als iCalendar. Serientermine sind bereits in einzelne Vorkommen
 * aufgelöst, daher erhält jedes Vorkommen eine eigene UID.
 */
class IcalFeed
{
    /**
     * @param  iterable<Event>  $events
     */
    public static function from(string $name, iterable $events): string
    {
        $calendar = new VCalendar(['PRODID' => '-//'.config('app.name').'//DE']);
        $calendar->add('X-WR-CALNAME', $name);
        $calendar->add('REFRESH-INTERVAL', 'PT1H', ['VALUE' => 'DURATION']);
        $calendar->add('X-PUBLISHED-TTL', 'PT1H');

        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'calendar';
        $utc = new DateTimeZone('UTC');

        foreach ($events as $event) {
            $place = $event->location
                ? implode(', ', array_filter([$event->location->name, $event->location->address]))
                : $event->location_raw;

            $entry = $calendar->createComponent('VEVENT', array_filter([
                'UID' => "{$event->group_id}-{$event->instance_key}@{$host}",
                'SUMMARY' => $event->title,
                'DESCRIPTION' => $event->description,
                'LOCATION' => $place,
                'URL' => $event->pageUrl(),
                'STATUS' => $event->isCancelled() ? 'CANCELLED' : 'CONFIRMED',
            ], filled(...)), false);
            $entry->add('DTSTAMP', ($event->updated_at ?? $event->starts_at)->copy()->setTimezone($utc));

            foreach (array_filter(['DTSTART' => $event->starts_at, 'DTEND' => $event->ends_at]) as $property => $date) {
                if ($event->all_day) {
                    $entry->add($property, $date->format('Ymd'), ['VALUE' => 'DATE']);
                } else {
                    $entry->add($property, $date->copy()->setTimezone($utc));
                }
            }

            $calendar->add($entry);
        }

        return $calendar->serialize();
    }
}
