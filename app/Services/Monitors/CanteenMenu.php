<?php

namespace App\Services\Monitors;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Speiseplan einer Mensa des Studierendenwerks Thüringen, gelesen aus dem
 * HTML-Fragment, das dessen Website nachlädt. Englische Speisepläne haben
 * eine eigene Nummer.
 */
class CanteenMenu
{
    public const URL = 'https://www.stw-thueringen.de/xhr/loadspeiseplan.html';

    /**
     * @return list<array{title: string, meals: list<array<string, mixed>>}>
     */
    public function fetch(int $canteenId, Carbon $date): array
    {
        $response = Http::timeout(30)->asForm()->post(self::URL, [
            'resources_id' => $canteenId,
            'date' => $date->format('d.m.Y'),
        ])->throw();

        return $this->parse($response->body());
    }

    /**
     * @return list<array{title: string, meals: list<array<string, mixed>>}>
     */
    public function parse(string $html): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $groups = [];

        foreach ($this->byClass($xpath, 'splGroupWrapper') as $wrapper) {
            $meals = array_map(fn (DOMElement $row) => $this->meal($xpath, $row), $this->byClass($xpath, 'rowMealInner', $wrapper));

            if ($meals !== []) {
                $groups[] = [
                    'title' => $this->text($xpath, 'splGroup', $wrapper) ?: '',
                    'meals' => $meals,
                ];
            }
        }

        return $groups;
    }

    /**
     * Preise: Studierende, Bedienstete, Gäste
     *
     * @return array{name: string, prices: list<float|null>, vegetarian: bool, vegan: bool, allergens: list<string>}
     */
    private function meal(DOMXPath $xpath, DOMElement $row): array
    {
        $icons = array_map(fn (DOMElement $icon) => basename((string) parse_url($icon->getAttribute('src'), PHP_URL_PATH), '.png'), $this->byClass($xpath, 'splIconMeal', $row));
        $prices = explode('/', $this->text($xpath, 'mealPreise', $row));
        $allergens = trim((string) preg_replace('/^Allergen(e|s):/', '', $this->text($xpath, 'allergene', $row)));

        return [
            'name' => $this->name($this->text($xpath, 'mealText', $row)),
            'prices' => array_map(fn (string $price) => is_numeric($price = str_replace(',', '.', trim(str_replace('€', '', $price)))) ? (float) $price : null, $prices),
            'vegetarian' => in_array('V', $icons, true),
            'vegan' => in_array('vegan', $icons, true),
            'allergens' => $allergens === '' ? [] : array_map('trim', explode(',', $allergens)),
        ];
    }

    private function name(string $name): string
    {
        $name = (string) preg_replace(
            ['/^(mensaVital|mensaInternational[^:]*|Burgertag)\s*:?\s*/iu', '/\s*!\s*/u', '/\s+,/u', '/(?<!\p{L})(mit|und|an|auf)(?=\p{Lu})/u'],
            ['', ' ', ',', '$1 '],
            $name,
        );

        return trim($name);
    }

    private function text(DOMXPath $xpath, string $class, DOMElement $context): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $this->byClass($xpath, $class, $context)[0]->textContent ?? ''));
    }

    /**
     * @return list<DOMElement>
     */
    private function byClass(DOMXPath $xpath, string $class, ?DOMElement $context = null): array
    {
        $nodes = $xpath->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]", $context ?? $xpath->document->documentElement);

        return $nodes === false ? [] : array_values(array_filter(iterator_to_array($nodes), fn ($node) => $node instanceof DOMElement));
    }
}
