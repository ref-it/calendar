<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\FeedEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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

        return response()->json($events->map(fn (Event $event) => FeedEvent::from($event)))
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
}
