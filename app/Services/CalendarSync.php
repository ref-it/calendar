<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Group;
use App\Models\Tag;
use App\Services\CalDav\CalDavClient;
use App\Services\CalDav\CalDavException;
use App\Support\WebUrl;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Throwable;

/**
 * Gleicht die Termine einer Gruppe mit ihrem CalDAV-Kalender ab.
 *
 * Wiederkehrende Termine werden innerhalb des konfigurierten Zeitfensters in
 * einzelne Vorkommen aufgelöst und als eigene Datensätze gespeichert. Termine,
 * die im Kalender nicht mehr vorhanden sind, werden entfernt.
 */
class CalendarSync
{
    public function __construct(
        private readonly CalDavClient $client,
        private readonly LocationMatcher $matcher,
        private readonly RecurrenceDescriber $recurrence,
    ) {}

    /**
     * @return int Anzahl der gespeicherten Termine
     *
     * @throws CalDavException
     */
    public function sync(Group $group): int
    {
        [$from, $to] = $this->window();

        try {
            $objects = $this->client->fetch($group, $from, $to);
            $events = $this->parse($objects, $from, $to);
            $this->store($group, $events, $from);
        } catch (Throwable $e) {
            $group->forceFill(['last_sync_error' => $e->getMessage()])->save();

            throw $e instanceof CalDavException ? $e : new CalDavException($e->getMessage(), previous: $e);
        }

        $group->forceFill(['last_synced_at' => now(), 'last_sync_error' => null])->save();

        return count($events);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(): array
    {
        return [
            CarbonImmutable::now()->subDays(config('calendar.sync_past_days'))->startOfDay(),
            CarbonImmutable::now()->addDays(config('calendar.sync_future_days'))->endOfDay(),
        ];
    }

    /**
     * Zerlegt iCalendar-Daten in einzelne Terminvorkommen.
     *
     * @param  list<string>  $objects
     * @return list<array<string, mixed>>
     */
    public function parse(array $objects, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = new DateTimeZone(config('app.timezone'));
        $events = [];

        foreach ($objects as $ics) {
            try {
                $calendar = Reader::read($ics, Reader::OPTION_FORGIVING);

                if (! $calendar instanceof VCalendar || ! isset($calendar->VEVENT)) {
                    continue;
                }

                // Die Regel steht nur am Serientermin; nach expand() fehlt sie.
                $recurrences = $this->recurrences($calendar, $tz);
                $expanded = $calendar->expand($from, $to, $tz);
            } catch (Throwable $e) {
                Log::warning('Kalendereintrag konnte nicht gelesen werden: '.$e->getMessage());

                continue;
            }

            foreach ($expanded->VEVENT ?? [] as $vevent) {
                if ($event = $this->toEvent($vevent, $tz, $recurrences)) {
                    $events[$event['instance_key']] = $event;
                }
            }
        }

        return array_values($events);
    }

    /**
     * Beschreibungen der Wiederholungsregeln je UID.
     *
     * @param  VCalendar&iterable<mixed>  $calendar
     * @return array<string, string>
     */
    private function recurrences(VCalendar $calendar, DateTimeZone $tz): array
    {
        $descriptions = [];

        foreach ($calendar->select('VEVENT') as $vevent) {
            if (! $vevent instanceof VEvent || ! isset($vevent->RRULE, $vevent->DTSTART, $vevent->UID) || isset($vevent->{'RECURRENCE-ID'})) {
                continue;
            }

            $start = CarbonImmutable::instance($vevent->DTSTART->getDateTime($tz))->setTimezone($tz);
            $description = $this->recurrence->describe((string) $vevent->RRULE, $start);

            if ($description !== null) {
                $descriptions[(string) $vevent->UID] = $description;
            }
        }

        return $descriptions;
    }

    /**
     * @param  VEvent&iterable<mixed>  $vevent
     * @param  array<string, string>  $recurrences  Beschreibungen der Wiederholung je UID
     * @return array<string, mixed>|null
     */
    private function toEvent(VEvent $vevent, DateTimeZone $tz, array $recurrences = []): ?array
    {
        if (! isset($vevent->DTSTART)) {
            return null;
        }

        $status = isset($vevent->STATUS) ? strtoupper((string) $vevent->STATUS) : null;
        $class = isset($vevent->CLASS) ? strtoupper((string) $vevent->CLASS) : 'PUBLIC';

        // Private Termine werden nicht veröffentlicht. Abgesagte bleiben
        // erhalten und werden öffentlich als abgesagt markiert.
        if ($class === 'PRIVATE') {
            return null;
        }

        $allDay = ! $vevent->DTSTART->hasTime();
        $start = CarbonImmutable::instance($vevent->DTSTART->getDateTime($tz))->setTimezone($tz);

        if (isset($vevent->DTEND)) {
            $end = CarbonImmutable::instance($vevent->DTEND->getDateTime($tz))->setTimezone($tz);
        } elseif (isset($vevent->DURATION)) {
            $end = $start->add($vevent->DURATION->getDateInterval());
        } else {
            $end = $allDay ? $start->addDay() : $start;
        }

        if ($end->lessThan($start)) {
            $end = $start;
        }

        $uid = isset($vevent->UID) ? (string) $vevent->UID : sha1($vevent->serialize());
        $recurrence = isset($vevent->{'RECURRENCE-ID'})
            ? $vevent->{'RECURRENCE-ID'}->getDateTime()->format('U')
            : $start->format('U');

        // Vertrauliche Termine erscheinen nur als "Belegt", ohne Details.
        $confidential = $class === 'CONFIDENTIAL';

        $tags = [];
        foreach ($vevent->select('CATEGORIES') as $categories) {
            foreach ($categories->getParts() as $part) {
                $part = trim((string) $part);
                if ($part !== '') {
                    $tags[] = $part;
                }
            }
        }

        return [
            'uid' => mb_substr($uid, 0, 255),
            'instance_key' => sha1($uid.'|'.$recurrence),
            'title' => $confidential ? 'Belegt' : mb_substr(trim((string) ($vevent->SUMMARY ?? '')) ?: '(ohne Titel)', 0, 255),
            'description' => $confidential ? null : (trim((string) ($vevent->DESCRIPTION ?? '')) ?: null),
            'location_raw' => $confidential ? null : (trim((string) ($vevent->LOCATION ?? '')) ?: null),
            'url' => $confidential ? null : WebUrl::sanitize((string) ($vevent->URL ?? '')),
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'all_day' => $allDay,
            'status' => $status,
            'recurrence' => $confidential ? null : ($recurrences[$uid] ?? null),
            'tags' => $confidential ? [] : array_values(array_unique($tags)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function store(Group $group, array $events, CarbonImmutable $from): void
    {
        $this->matcher->refresh();

        DB::transaction(function () use ($group, $events, $from) {
            $rows = array_map(fn (array $event) => [
                ...collect($event)->except('tags')->all(),
                'group_id' => $group->id,
                'location_id' => $this->matcher->match($event['location_raw']),
            ], $events);

            foreach (array_chunk($rows, 200) as $chunk) {
                Event::upsert($chunk, ['group_id', 'instance_key'], [
                    'location_id', 'uid', 'title', 'description', 'location_raw', 'url',
                    'starts_at', 'ends_at', 'all_day', 'status', 'recurrence', 'updated_at',
                ]);
            }

            // Termine im Zeitfenster entfernen, die es im Kalender nicht mehr gibt.
            // Ältere Termine bleiben als Archiv erhalten.
            $keep = array_flip(array_column($events, 'instance_key'));
            $stale = Event::query()
                ->where('group_id', $group->id)
                ->where(fn ($q) => $q->where('ends_at', '>=', $from)->orWhere('starts_at', '>=', $from))
                ->pluck('instance_key', 'id')
                ->reject(fn (string $key) => isset($keep[$key]))
                ->keys();

            foreach ($stale->chunk(500) as $ids) {
                Event::whereKey($ids->all())->delete();
            }

            $this->syncTags($group, $events);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function syncTags(Group $group, array $events): void
    {
        $names = collect($events)->pluck('tags')->flatten()
            ->unique(fn (string $name) => Tag::slugFor($name));

        $tagIds = Tag::whereIn('slug', $names->map(fn ($n) => Tag::slugFor($n))->all())->pluck('id', 'slug');

        foreach ($names as $name) {
            $slug = Tag::slugFor($name);
            if (! $tagIds->has($slug)) {
                $tagIds[$slug] = Tag::create(['name' => mb_substr($name, 0, 255), 'slug' => $slug])->id;
            }
        }

        $eventIds = collect();
        foreach (array_chunk(array_column($events, 'instance_key'), 500) as $keys) {
            $eventIds = $eventIds->union(
                Event::where('group_id', $group->id)->whereIn('instance_key', $keys)->pluck('id', 'instance_key')
            );
        }

        $pivot = [];
        foreach ($events as $event) {
            foreach ($event['tags'] as $name) {
                $pivot[$eventIds[$event['instance_key']].'-'.$tagIds[Tag::slugFor($name)]] = [
                    'event_id' => $eventIds[$event['instance_key']],
                    'tag_id' => $tagIds[Tag::slugFor($name)],
                ];
            }
        }

        foreach ($eventIds->values()->chunk(500) as $ids) {
            DB::table('event_tag')->whereIn('event_id', $ids->all())->delete();
        }

        foreach (array_chunk(array_values($pivot), 500) as $chunk) {
            DB::table('event_tag')->insert($chunk);
        }
    }
}
