<?php

namespace App\Services\Monitors;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Vorhersage einer DWD-Station aus der Schnittstelle der WarnWetter-App,
 * aufbereitet für die Anzeige auf Monitoren.
 */
class DwdWeather
{
    public const URL = 'https://app-prod-ws.warnwetter.de/v30/stationOverviewExtended';

    private const HOURS = 24;

    private const DAYS = 7;

    /**
     * DWD-Symbolcode => [Meteocons-Icon, Beschreibung]; „%“ wird zu day oder night.
     */
    public const ICONS = [
        1 => ['clear-%', 'Klar'],
        2 => ['partly-cloudy-%', 'Leicht bewölkt'],
        3 => ['overcast-%', 'Stark bewölkt'],
        4 => ['overcast', 'Bedeckt'],
        5 => ['fog-%', 'Nebel'],
        6 => ['fog-%', 'Nebel mit Glätte'],
        7 => ['drizzle', 'Leichter Regen'],
        8 => ['rain', 'Regen'],
        9 => ['rain', 'Starker Regen'],
        10 => ['sleet', 'Leichter Regen mit Glätte'],
        11 => ['sleet', 'Starker Regen mit Glätte'],
        12 => ['sleet', 'Regen mit etwas Schnee'],
        13 => ['sleet', 'Regen mit mehr Schnee'],
        14 => ['snow', 'Leichter Schnee'],
        15 => ['snow', 'Schnee'],
        16 => ['snow', 'Starker Schnee'],
        17 => ['hail', 'Hagel'],
        18 => ['partly-cloudy-%-drizzle', 'Sonnig mit leichtem Regen'],
        19 => ['partly-cloudy-%-rain', 'Sonnig mit starkem Regen'],
        20 => ['partly-cloudy-%-sleet', 'Sonnig mit Regen und etwas Schnee'],
        21 => ['partly-cloudy-%-sleet', 'Sonnig mit Regen und mehr Schnee'],
        22 => ['partly-cloudy-%-snow', 'Sonnig mit etwas Schnee'],
        23 => ['partly-cloudy-%-snow', 'Sonnig mit mehr Schnee'],
        24 => ['partly-cloudy-%-hail', 'Sonnig mit Hagel'],
        25 => ['partly-cloudy-%-hail', 'Sonnig mit starkem Hagel'],
        26 => ['thunderstorms-%', 'Gewitter'],
        27 => ['thunderstorms-%-rain', 'Gewitter mit Regen'],
        28 => ['thunderstorms-rain', 'Gewitter mit starkem Regen'],
        29 => ['thunderstorms-%-rain', 'Gewitter mit Hagel'],
        30 => ['thunderstorms-rain', 'Gewitter mit starkem Hagel'],
        31 => ['wind', 'Wind'],
    ];

    public const UNKNOWN_ICON = 'not-available';

    public function __construct(private DwdStations $stations) {}

    /**
     * @return array<string, mixed>|null
     */
    public function fetch(string $stationId): ?array
    {
        $response = Http::timeout(30)->retry(2, 5000)->get(self::URL, ['stationIds' => $stationId])->throw();
        $overview = $response->json($stationId);

        return is_array($overview) ? $this->normalize($overview, $this->stations->find($stationId), now()) : null;
    }

    /**
     * Temperaturen und Niederschlag liefert der DWD in Zehnteln, die
     * Sonnenscheindauer in Zehntelminuten, Zeitpunkte in Millisekunden.
     *
     * @param  array<string, mixed>  $overview
     * @param  array{id: string, name: string, lat: float, lon: float}|null  $station
     * @return array<string, mixed>
     */
    public function normalize(array $overview, ?array $station, Carbon $now): array
    {
        $forecast = $overview['forecast1'] ?? [];
        $start = (int) ($forecast['start'] ?? 0);
        $step = (int) ($forecast['timeStep'] ?? 3_600_000) ?: 3_600_000;
        $temperatures = $forecast['temperature'] ?? [];
        $icons = $forecast['icon'] ?? [];
        $isDay = $forecast['isDay'] ?? [];
        $first = max(0, (int) floor(($now->getTimestampMs() - $start) / $step));
        $timezone = (string) config('app.timezone');
        $time = fn (?int $ms) => $ms ? Carbon::createFromTimestampMs($ms)->setTimezone($timezone) : null;

        $hours = [];
        for ($i = $first; $i < min(count($temperatures), count($icons), $first + self::HOURS); $i++) {
            if ($temperatures[$i] === null || $icons[$i] === null) {
                continue;
            }

            $hours[] = [
                'time' => $time($start + $i * $step)?->toIso8601String(),
                'temperature' => round($temperatures[$i] / 10, 1),
                ...$this->icon((int) $icons[$i], ($isDay[$i] ?? true) === false),
            ];
        }

        $days = array_slice($overview['days'] ?? [], 0, self::DAYS);
        $today = collect($days)->firstWhere('dayDate', $now->copy()->setTimezone($timezone)->toDateString());

        return [
            'station' => $station['name'] ?? null,
            'sunrise' => $time($today['sunrise'] ?? null)?->format('H:i'),
            'sunset' => $time($today['sunset'] ?? null)?->format('H:i'),
            'hours' => $hours,
            'days' => array_map(fn (array $day) => [
                'date' => $day['dayDate'] ?? null,
                'min' => isset($day['temperatureMin']) ? round($day['temperatureMin'] / 10, 1) : null,
                'max' => isset($day['temperatureMax']) ? round($day['temperatureMax'] / 10, 1) : null,
                'precipitation' => isset($day['precipitation']) ? round($day['precipitation'] / 10, 1) : null,
                'sunshine' => isset($day['sunshine']) ? round($day['sunshine'] / 600, 1) : null,
                ...$this->icon((int) ($day['icon'] ?? 0), false),
            ], $days),
        ];
    }

    /**
     * @return array{icon: string, description: string}
     */
    private function icon(int $code, bool $night): array
    {
        [$icon, $description] = self::ICONS[$code] ?? [self::UNKNOWN_ICON, ''];

        return ['icon' => str_replace('%', $night ? 'night' : 'day', $icon), 'description' => $description];
    }
}
