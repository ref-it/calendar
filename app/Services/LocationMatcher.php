<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Location;

/**
 * Ordnet die freie Ortsangabe eines Termins (z. B. "Gemeindesaal, Hauptstr. 1")
 * einem angelegten Ort zu. Verglichen wird mit dem Namen und den Aliassen
 * jedes Orts; der längste passende Begriff gewinnt.
 */
class LocationMatcher
{
    /** @var list<array{term: non-empty-string, location_id: int}>|null */
    private ?array $terms = null;

    public static function normalize(?string $value): string
    {
        $value = mb_strtolower((string) $value);
        $value = strtr($value, ['ß' => 'ss']);
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '';

        return trim($value);
    }

    public function match(?string $raw): ?int
    {
        $haystack = static::normalize($raw);

        if ($haystack === '') {
            return null;
        }

        $haystack = " {$haystack} ";

        foreach ($this->terms() as $entry) {
            if (str_contains($haystack, " {$entry['term']} ")) {
                return $entry['location_id'];
            }
        }

        return null;
    }

    /**
     * Ordnet alle gespeicherten Termine neu zu. Gibt die Anzahl der
     * geänderten Termine zurück.
     */
    public function rematchAll(): int
    {
        $this->refresh();
        $changed = 0;

        Event::query()
            ->select('location_raw')
            ->distinct()
            ->pluck('location_raw')
            ->each(function (?string $raw) use (&$changed) {
                $locationId = $this->match($raw);

                $changed += Event::query()
                    ->when($raw === null, fn ($q) => $q->whereNull('location_raw'), fn ($q) => $q->where('location_raw', $raw))
                    ->where(fn ($q) => $locationId === null
                        ? $q->whereNotNull('location_id')
                        : $q->whereNull('location_id')->orWhere('location_id', '!=', $locationId))
                    ->update(['location_id' => $locationId]);
            });

        return $changed;
    }

    public function refresh(): static
    {
        $this->terms = null;

        return $this;
    }

    /**
     * Suchbegriffe aller Orte, längste zuerst.
     *
     * @return list<array{term: non-empty-string, location_id: int}>
     */
    private function terms(): array
    {
        return $this->terms ??= array_values(Location::query()
            ->get(['id', 'name', 'aliases'])
            ->toBase()
            ->flatMap(fn (Location $location) => collect($location->matchTerms())
                ->map(fn (string $term) => ['term' => static::normalize($term), 'location_id' => $location->id]))
            ->filter(fn (array $entry) => $entry['term'] !== '')
            ->sortByDesc(fn (array $entry) => mb_strlen($entry['term']))
            ->all());
    }
}
