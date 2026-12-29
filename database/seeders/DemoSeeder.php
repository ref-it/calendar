<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Services\LocationMatcher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Beispieldaten, um Kalender, Filter und Karte ohne Nextcloud auszuprobieren:
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    /**
     * Beispielorte; werden auch von der Testumgebung verwendet.
     */
    public static function seedLocations(): void
    {
        foreach ([
            ['name' => 'Gemeindehaus', 'aliases' => ['Gemeindesaal'], 'address' => 'Kirchplatz 1, 10178 Berlin', 'latitude' => 52.5190, 'longitude' => 13.4010,
                'description' => "Großer Saal im Erdgeschoss, barrierefreier Eingang über den Hof.\nParkplätze sind begrenzt, bitte mit Bus oder Bahn anreisen.",
                'url' => 'https://gemeindehaus.example.org', 'social_links' => ['instagram' => 'https://www.instagram.com/gemeindehaus.example']],
            ['name' => 'Sporthalle Nord', 'aliases' => ['Halle Nord'], 'address' => 'Sportweg 5, 13353 Berlin', 'latitude' => 52.5430, 'longitude' => 13.3510],
            ['name' => 'Stadtbibliothek', 'aliases' => ['Bibliothek'], 'address' => 'Breite Straße 30, 10178 Berlin', 'latitude' => 52.5145, 'longitude' => 13.4030],
            ['name' => 'Jugendzentrum', 'aliases' => ['JuZ'], 'address' => 'Parkstraße 12, 10405 Berlin', 'latitude' => 52.5350, 'longitude' => 13.4250,
                'description' => 'Offener Treff mit Werkstatt, Bandraum und Garten.', 'url' => 'https://juz.example.org'],
        ] as $data) {
            Location::firstOrCreate(['name' => $data['name']], $data);
        }
    }

    public function run(): void
    {
        $groups = collect([
            ['name' => 'Chor', 'color' => '#2563eb'],
            ['name' => 'Jugendgruppe', 'color' => '#16a34a'],
            ['name' => 'Sportverein', 'color' => '#ea580c'],
        ])->map(fn (array $data, int $i) => Group::firstOrCreate(['name' => $data['name']], [...$data, ...self::groupProfile($data['name']), 'sort_order' => $i]));

        static::seedLocations();

        $tags = collect(['Probe', 'Konzert', 'Training', 'Ausflug', 'Offen für alle'])
            ->mapWithKeys(fn (string $name) => [$name => Tag::firstOrCreate(['slug' => Tag::slugFor($name)], ['name' => $name])->id]);

        $start = Carbon::now()->startOfWeek();

        $templates = [
            // [Gruppe, Titel, Wochentag, Uhrzeit, Dauer (min), Ort, Tags, wöchentlich]
            [0, 'Chorprobe', 1, '19:30', 120, 'Gemeindesaal, Kirchplatz 1', ['Probe'], true],
            [1, 'Gruppenstunde', 3, '17:00', 90, 'JuZ', ['Offen für alle'], true],
            [2, 'Training', 2, '18:00', 90, 'Sporthalle Nord', ['Training'], true],
            [2, 'Training', 4, '18:00', 90, 'Halle Nord, Eingang B', ['Training'], true],
            [0, 'Adventskonzert', 6, '17:00', 120, 'Stadtkirche St. Marien', ['Konzert', 'Offen für alle'], false],
            [1, 'Lesenacht', 5, '19:00', 240, 'Stadtbibliothek', ['Offen für alle'], false],
            [1, 'Ausflug in den Zoo', 6, null, null, 'Treffpunkt Hauptbahnhof', ['Ausflug'], false],
        ];

        foreach ($groups as $group) {
            $group->events()->delete();
        }

        foreach ($templates as $t => [$groupIndex, $title, $weekday, $time, $minutes, $location, $tagNames, $weekly]) {
            foreach ($weekly ? range(-2, 10) : [$t % 3 + 1] as $week) {
                $day = $start->copy()->addWeeks($week)->addDays($weekday - 1);
                $startsAt = $time ? $day->copy()->setTimeFromTimeString($time) : $day->copy()->startOfDay();

                $event = Event::create([
                    'group_id' => $groups[$groupIndex]->id,
                    'uid' => "demo-{$t}@example.org",
                    'instance_key' => sha1("demo-{$t}|{$startsAt->timestamp}"),
                    'title' => $title,
                    'description' => "Beispielveranstaltung „{$title}“.\nWeitere Informationen folgen.",
                    'location_raw' => $location,
                    'starts_at' => $startsAt,
                    'ends_at' => $time ? $startsAt->copy()->addMinutes($minutes ?? 60) : $startsAt->copy()->addDay(),
                    'all_day' => $time === null,
                ]);

                $event->tags()->sync($tags->only($tagNames)->values());
            }
        }

        app(LocationMatcher::class)->rematchAll();
    }

    /**
     * Beispielangaben für die öffentliche Seite einer Gruppe.
     *
     * @return array{description?: string, url?: string, social_links?: array<string, string>}
     */
    public static function groupProfile(string $name): array
    {
        return match ($name) {
            'Chor' => [
                'description' => "Wir singen weltliche und geistliche Chormusik aus fünf Jahrhunderten.\nNeue Stimmen sind jederzeit willkommen, Notenkenntnisse sind keine Voraussetzung.",
                'url' => 'https://chor.example.org',
                'social_links' => ['mastodon' => 'https://mastodon.social/@chor_example', 'instagram' => 'https://www.instagram.com/chor.example'],
            ],
            'Jugendgruppe' => [
                'description' => 'Treffen, Ausflüge und Freizeiten für alle zwischen 12 und 18 Jahren.',
                'url' => 'https://jugend.example.org',
                'social_links' => ['instagram' => 'https://www.instagram.com/jugend.example'],
            ],
            'Sportverein' => [
                'description' => 'Training und Turniere in der Sporthalle Nord, für Einsteiger und Fortgeschrittene.',
                'url' => 'https://sport.example.org',
                'social_links' => ['facebook' => 'https://www.facebook.com/sport.example', 'youtube' => 'https://www.youtube.com/@sport.example'],
            ],
            default => [],
        };
    }
}
