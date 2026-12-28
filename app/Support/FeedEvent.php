<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Tag;
use Illuminate\Support\Str;

/**
 * Termin im Format von FullCalendar, für den Feed und die Termindetails.
 */
class FeedEvent
{
    /**
     * @return array<string, mixed>
     */
    public static function from(Event $event): array
    {
        $location = $event->location;

        return [
            'id' => (string) $event->id,
            'title' => $event->title,
            'start' => $event->all_day ? $event->starts_at->toDateString() : $event->starts_at->toIso8601String(),
            'end' => $event->ends_at
                ? ($event->all_day ? $event->ends_at->toDateString() : $event->ends_at->toIso8601String())
                : null,
            'allDay' => $event->all_day,
            'backgroundColor' => $event->group->color,
            'borderColor' => $event->group->color,
            'textColor' => self::contrastColor($event->group->color),
            'classNames' => $event->isCancelled() ? ['is-cancelled'] : [],
            'extendedProps' => [
                'page' => $event->pageUrl(),
                'group' => ['name' => $event->group->name, 'slug' => $event->group->slug, 'color' => $event->group->color, 'page' => $event->group->pageUrl()],
                'location' => $location ? [
                    'name' => $location->name,
                    'slug' => $location->slug,
                    'page' => $location->pageUrl(),
                    'address' => $location->address,
                    'description' => $location->description,
                    'url' => $location->url,
                    'lat' => $location->latitude,
                    'lng' => $location->longitude,
                    'mapUrl' => $location->mapUrl(),
                ] : null,
                'locationRaw' => $event->location_raw,
                'description' => $event->description ? Str::limit($event->description, 5000) : null,
                'link' => $event->link(),
                'recurrence' => $event->recurrence,
                'cancelled' => $event->isCancelled(),
                'tags' => $event->tags->map(fn (Tag $tag) => ['name' => $tag->name, 'slug' => $tag->slug])->values(),
            ],
        ];
    }

    private static function contrastColor(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return '#ffffff';
        }

        [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

        return $luminance > 0.6 ? '#18181b' : '#ffffff';
    }
}
