<?php

namespace App\Support;

use App\Http\Controllers\EventFeedController;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection;

/**
 * Gemeinsame Auswahllisten für Kalenderansicht, Einbettung und Code-Generator.
 */
class CalendarOptions
{
    /** Erlaubte FullCalendar-Ansichten mit Beschriftung. */
    public const VIEWS = [
        'listUpcoming' => 'Liste ab heute',
        'dayGridMonth' => 'Monat',
        'timeGridWeek' => 'Woche',
        'timeGridDay' => 'Tag',
        'listWeek' => 'Liste (Woche)',
        'listMonth' => 'Liste (Monat)',
        'listYear' => 'Liste (Jahr)',
    ];

    /** Standardansicht der Einbettung: alle anstehenden Termine als Liste. */
    public const EMBED_VIEW = 'listUpcoming';

    /**
     * Tage ab heute, die die Ansicht „Liste ab heute“ umfasst: der
     * synchronisierte Zeitraum, begrenzt auf die größte Abfrage des Feeds.
     */
    public static function upcomingDays(): int
    {
        return max(1, min((int) config('calendar.sync_future_days'), EventFeedController::MAX_DAYS));
    }

    /**
     * @return Collection<int, Group>
     */
    public static function groups(): Collection
    {
        return Group::query()->public()->ordered()->get(['id', 'name', 'slug', 'color', 'description']);
    }

    /**
     * Orte, an denen mindestens ein Termin einer öffentlichen Gruppe stattfindet.
     *
     * @return Collection<int, Location>
     */
    public static function locations(): Collection
    {
        return Location::query()
            ->whereHas('events', fn ($q) => $q->whereHas('group', fn ($q) => $q->public()))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'address', 'latitude', 'longitude']);
    }

    /**
     * Sichtbare Tags, die an mindestens einem Termin hängen.
     *
     * @return Collection<int, Tag>
     */
    public static function tags(): Collection
    {
        return Tag::query()
            ->visible()
            ->whereHas('events', fn ($q) => $q->whereHas('group', fn ($q) => $q->public()))
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
    }

    /**
     * Adresse mit Filtern als Arrays (groups[0]=chor&groups[1]=sport), in der
     * Schreibweise, die auch Livewire im Kalender verwendet (mit [] statt Index
     * schreibt Livewire die Adresse fehlerhaft um). Leere Werte entfallen.
     *
     * @param  array<string, string|list<string>|null>  $params
     */
    public static function url(string $base, array $params): string
    {
        $parts = [];

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                foreach (array_values(array_filter($value, fn ($item) => $item !== '')) as $index => $item) {
                    $parts[] = rawurlencode($key)."[{$index}]=".rawurlencode($item);
                }
            } elseif ($value !== null && $value !== '') {
                $parts[] = rawurlencode($key).'='.rawurlencode($value);
            }
        }

        return $parts ? $base.'?'.implode('&', $parts) : $base;
    }

    /**
     * Slugs aus der URL: als Array (tags[0]=a&tags[1]=b) oder, für ältere
     * Einbettungen, als kommagetrennte Liste (tags=a,b).
     *
     * @return list<string>
     */
    public static function slugList(mixed $value): array
    {
        if (is_array($value)) {
            $value = implode(',', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value));
        }

        return array_values(array_filter(array_map('trim', explode(',', is_scalar($value) ? (string) $value : ''))));
    }
}
