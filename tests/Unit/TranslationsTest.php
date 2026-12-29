<?php

use App\Support\Locale;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * @return array<string, string>
 */
function translationLines(string $locale, string $file): array
{
    return Arr::dot(require lang_path("{$locale}/{$file}.php"));
}

/** @return list<string> */
function translationFiles(): array
{
    return collect(File::files(lang_path(Locale::DEFAULT)))
        ->map(fn ($file) => $file->getBasename('.php'))
        // im Framework auf Englisch enthalten
        ->reject(fn (string $name) => in_array($name, ['pagination', 'validation'], true))
        ->values()->all();
}

test('all languages have the same texts and placeholders', function (string $locale) {
    foreach (translationFiles() as $file) {
        $default = translationLines(Locale::DEFAULT, $file);
        $lines = translationLines($locale, $file);
        // Sprüche dürfen je Sprache verschieden viele sein
        $keys = fn (array $lines) => collect($lines)->keys()->reject(fn ($key) => Str::startsWith((string) $key, 'closed_messages'))->sort()->values()->all();

        expect($keys($lines))->toBe($keys($default), "lang/{$locale}/{$file}.php");

        foreach (Arr::except($default, []) as $key => $text) {
            if ($file === 'formats' && ! str_contains($text, ':') || ! isset($lines[$key])) {
                continue;
            }

            $placeholders = fn (string $text) => collect(Str::matchAll('/(?<![\w:]):([a-z]+)/', $text))->unique()->sort()->values()->all();
            expect($placeholders($lines[$key]))->toBe($placeholders($text), "{$file}.{$key}")
                ->and(substr_count($lines[$key], '|'))->toBe(substr_count($text, '|'), "{$file}.{$key}");
        }
    }
})->with(fn () => array_keys(Locale::NAMES));

test('all texts used in the code exist and all existing texts are used', function () {
    $code = collect([...File::allFiles(app_path()), ...File::allFiles(resource_path('views')), ...File::allFiles(resource_path('js'))])
        ->map(fn ($file) => $file->getContents())->implode("\n");

    $used = Str::matchAll('/(?:\b__|trans_choice|TranslatedTitle)\(\s*[\'"]([\w.]+)[\'"]/', $code)->unique();
    $files = translationFiles();
    $known = collect($files)->flatMap(fn (string $file) => collect(translationLines(Locale::DEFAULT, $file))->keys()->map(fn ($key) => "{$file}.{$key}"));

    $missing = $used->reject(fn (string $key) => $known->contains(fn (string $line) => $line === $key || str_starts_with($line, "{$key}.")) || str_ends_with($key, '.'));
    expect($missing->values()->all())->toBe([]);

    // zusammengesetzte Schlüssel und Texte, die als Ganzes an ein Skript gehen
    $dynamic = ['monitor.', 'calendar.script.', 'calendar.views.', 'admin.monitors.slides.', 'formats.week', 'legal.', 'common.theme_'];
    $unused = $known->reject(fn (string $key) => $used->contains($key) || Str::startsWith($key, $dynamic));
    expect($unused->values()->all())->toBe([]);
});
