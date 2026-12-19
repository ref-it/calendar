<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Ermittelt Koordinaten zu einer Adresse über einen Nominatim-kompatiblen Dienst.
 *
 * Hinweis: Der öffentliche Nominatim-Server erlaubt höchstens eine Anfrage pro
 * Sekunde; für die gelegentliche Nutzung im Admin-Backend genügt das.
 */
class Geocoder
{
    /**
     * @return array{lat: float, lng: float, label: string}|null
     */
    public function lookup(string $query): ?array
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        try {
            $response = Http::timeout(10)
                ->withUserAgent(config('app.name').' (Laravel calendar)')
                ->acceptJson()
                ->get(rtrim((string) config('calendar.geocoder_url'), '/').'/search', [
                    'q' => $query,
                    'format' => 'jsonv2',
                    'limit' => 1,
                    'accept-language' => app()->getLocale(),
                ]);
        } catch (ConnectionException) {
            return null;
        }

        /** @var array<int, array{lat?: string, lon?: string, display_name?: string}>|null $results */
        $results = $response->successful() ? $response->json() : null;
        $first = $results[0] ?? null;

        if (! isset($first['lat'], $first['lon'])) {
            return null;
        }

        return [
            'lat' => round((float) $first['lat'], 7),
            'lng' => round((float) $first['lon'], 7),
            'label' => (string) ($first['display_name'] ?? $query),
        ];
    }
}
