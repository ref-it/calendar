<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * JSON-Feed im Format von FullCalendar. Wird von der normalen Ansicht und
 * der Einbettung genutzt und ist öffentlich (nur Gruppen mit "öffentlich").
 *
 * Parameter: start, end (ISO 8601), groups, locations, tags (kommagetrennte
 * Slugs oder Arrays), q (Volltextsuche).
 */
class EventFeedController extends Controller
{
    /** Größter abgefragter Zeitraum in Tagen (Schutz vor übermäßig großen Abfragen). */
    public const MAX_DAYS = 400;

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        $from = Carbon::parse($request->input('start'))->setTimezone(config('app.timezone'));
        $to = Carbon::parse($request->input('end'))->setTimezone(config('app.timezone'));

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $to = $from->copy()->addDays(self::MAX_DAYS);
        }

        $groups = $this->list($request, 'groups');
        $locations = $this->list($request, 'locations');
        $tags = $this->list($request, 'tags');
        $search = trim((string) $request->input('q'));

        $events = Event::query()
            ->with(['group', 'location', 'tags' => fn ($q) => $q->visible()->orderBy('name')])
            ->between($from, $to)
            ->withoutPastCancelled()
            ->whereHas('group', fn ($q) => $q->public()->when($groups, fn ($q) => $q->whereIn('slug', $groups)))
            ->when($locations, fn ($q) => $q->whereHas('location', fn ($q) => $q->whereIn('slug', $locations)))
            ->when($tags, fn ($q) => $q->whereHas('tags', fn ($q) => $q->whereIn('slug', $tags)))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('title', "%{$search}%")
                ->orWhereLike('description', "%{$search}%")
                ->orWhereLike('location_raw', "%{$search}%")
                ->orWhereHas('location', fn ($q) => $q->whereLike('name', "%{$search}%"))))
            ->orderBy('starts_at')
            ->limit(2000)
            ->get();

        return response()->json($events->map(fn (Event $event) => $this->transform($event)))
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * @return list<string>
     */
    private function list(Request $request, string $key): array
    {
        $value = $request->input($key);

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        return array_values(collect(is_array($value) ? $value : [])
            ->map(fn ($v) => trim(is_scalar($v) ? (string) $v : ''))
            ->filter()
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(Event $event): array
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
            'url' => null,
            'backgroundColor' => $event->group->color,
            'borderColor' => $event->group->color,
            'textColor' => $this->contrastColor($event->group->color),
            'classNames' => $event->isCancelled() ? ['is-cancelled'] : [],
            'extendedProps' => [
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

    private function contrastColor(string $hex): string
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
