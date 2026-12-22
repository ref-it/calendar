<?php

namespace App\Services\Monitors;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Stationskatalog der DWD-Vorhersagen (MOSMIX): Kennung, Name und Lage.
 */
class DwdStations
{
    public const CATALOG_URL = 'https://www.dwd.de/DE/leistungen/met_verfahren_mosmix/mosmix_stationskatalog.cfg?view=nasPublication&nn=16102';

    /**
     * @return list<array{id: string, name: string, lat: float, lon: float}>
     */
    public function all(): array
    {
        return Cache::remember('dwd-stations', now()->addDay(), function () {
            return $this->parse(Http::timeout(30)->get(self::CATALOG_URL)->throw()->body());
        });
    }

    /**
     * @return array{id: string, name: string, lat: float, lon: float}|null
     */
    public function find(string $id): ?array
    {
        return collect($this->all())->firstWhere('id', $id);
    }

    /**
     * @return list<array{id: string, name: string, lat: float, lon: float}>
     */
    public function search(string $term, int $limit = 10): array
    {
        $term = mb_strtolower(trim($term));

        if ($term === '') {
            return [];
        }

        return array_values(collect($this->all())
            ->filter(fn (array $station) => str_contains(mb_strtolower($station['name']), $term) || $station['id'] === strtoupper($term))
            ->sortBy(fn (array $station) => [! str_starts_with(mb_strtolower($station['name']), $term), $station['name']])
            ->take($limit)
            ->all());
    }

    /**
     * @return list<array{id: string, name: string, lat: float, lon: float}>
     */
    public function parse(string $catalog): array
    {
        $stations = [];

        foreach (explode("\n", $catalog) as $line) {
            $tokens = preg_split('/\s+/', trim($line)) ?: [];

            if (count($tokens) < 5) {
                continue;
            }

            [$lat, $lon, $elevation] = array_slice($tokens, -3);

            if (! is_numeric($lat) || ! is_numeric($lon) || ! is_numeric($elevation)) {
                continue;
            }

            $id = $tokens[0];
            $name = implode(' ', array_slice($tokens, 2, -3));

            if ($name === '') {
                continue;
            }

            $stations[] = [
                'id' => $id,
                'name' => $this->displayName($name),
                'lat' => $this->decimal((float) $lat),
                'lon' => $this->decimal((float) $lon),
            ];
        }

        return $stations;
    }

    /**
     * Der Katalog schreibt Namen in Großbuchstaben und Umlaute aus (UE, OE, AE).
     */
    private function displayName(string $name): string
    {
        $name = preg_replace(['/(?<!Q)UE/', '/OE/', '/AE/'], ['Ü', 'Ö', 'Ä'], $name) ?? $name;

        return mb_convert_case($name, MB_CASE_TITLE);
    }

    /**
     * Koordinaten im Katalog: Grad und Minuten (48.10 = 48° 10').
     */
    private function decimal(float $value): float
    {
        $sign = $value < 0 ? -1 : 1;
        $degrees = floor(abs($value));
        $minutes = round((abs($value) - $degrees) * 100, 4);

        return round($sign * ($degrees + $minutes / 60), 4);
    }
}
