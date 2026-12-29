<?php

namespace App\Services\Lara;

use App\Models\Event;
use App\Services\CalDav\CalDavException;
use App\Support\WebUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

/**
 * Ruft die Veranstaltungen einer Sektion aus Lara ab (https://github.com/ILSCeV/Lara),
 * z. B. https://lara.example.org/api/events/<sektion>
 *
 * Die Antwort enthält nur laufende und künftige Veranstaltungen.
 */
class LaraClient
{
    /**
     * @return list<array<string, mixed>>
     *
     * @throws CalDavException
     */
    public function fetch(string $url): array
    {
        try {
            $response = Http::timeout(config('calendar.http_timeout'))
                ->withUserAgent(config('app.name').' Calendar Sync')
                ->acceptJson()
                ->get($url);
        } catch (ConnectionException $e) {
            throw new CalDavException(__('admin.sync.unreachable', ['message' => $e->getMessage()]), previous: $e);
        }

        if ($response->status() === 404) {
            throw new CalDavException(__('admin.sync.lara_not_found'));
        }

        $events = $response->successful() ? $response->json('events') : null;

        if (! is_array($events)) {
            throw new CalDavException(__('admin.sync.lara_unreadable', ['status' => $response->status()]));
        }

        return array_values(array_filter($events, fn ($event) => is_array($event) && is_string($event['import_id'] ?? null) && $event['import_id'] !== ''));
    }

    /**
     * Lara leitet import_id nur aus der laufenden Nummer ab, eindeutig ist sie erst mit dem Host.
     */
    public static function instanceKey(string $url, string $importId): string
    {
        return sha1('lara|'.strtolower((string) parse_url($url, PHP_URL_HOST)).'|'.$importId);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>|null null, wenn Pflichtangaben fehlen oder ungültig sind
     */
    public function toEvent(array $event, string $url): ?array
    {
        $validator = Validator::make($event, [
            'import_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string'],
            'start' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i:s'],
            'end' => ['required', 'date_format:Y-m-d'],
            'end_time' => ['required', 'date_format:H:i:s'],
            'place' => ['nullable', 'string'],
            'marquee' => ['nullable', 'string'],
            'link' => ['nullable', 'string'],
            'cancelled' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return null;
        }

        $start = CarbonImmutable::parse($event['start'].' '.$event['start_time']);
        $end = CarbonImmutable::parse($event['end'].' '.$event['end_time'])->max($start);

        return [
            'uid' => $event['import_id'],
            'instance_key' => self::instanceKey($url, $event['import_id']),
            'title' => mb_substr(trim($event['name']), 0, 255),
            'description' => trim($event['marquee'] ?? '') ?: null,
            'location_raw' => trim($event['place'] ?? '') ?: null,
            'url' => WebUrl::sanitize($event['link'] ?? null),
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'all_day' => false,
            'status' => ($event['cancelled'] ?? false) ? Event::STATUS_CANCELLED : null,
            'recurrence' => null,
            'tags' => [],
        ];
    }
}
