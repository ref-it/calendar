<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Macht Webadressen in einfachem Text (Beschreibungen aus dem Kalender) anklickbar.
 */
final class LinkedText
{
    private const URL = '~(?<![\p{L}\p{N}@/._-])(?:https?://|www\.)[^\s<>"\'/„“”«»][^\s<>"„“”«»]*~iu';

    /**
     * Zerlegt den Text in Abschnitte mit und ohne Link. Gekürzt wird nie mitten in einer Adresse.
     *
     * @return list<array{text: string, url: string|null}>
     */
    public static function parts(string $text, ?int $limit = null): array
    {
        preg_match_all(self::URL, $text, $matches, PREG_OFFSET_CAPTURE);

        $parts = [];
        $position = 0;

        foreach ($matches[0] as [$match, $offset]) {
            $address = self::withoutPunctuation($match);

            if ($offset > $position) {
                $parts[] = ['text' => substr($text, $position, $offset - $position), 'url' => null];
            }

            $parts[] = ['text' => $address, 'url' => stripos($address, 'www.') === 0 ? 'https://'.$address : $address];
            $position = $offset + strlen($address);
        }

        if ($position < strlen($text)) {
            $parts[] = ['text' => substr($text, $position), 'url' => null];
        }

        return $limit === null ? $parts : self::limit($parts, $limit);
    }

    /**
     * @param  string  $attributes  Attribute der Links, unverändert ausgegeben
     */
    public static function html(string $text, string $attributes = 'class="text-link"', ?int $limit = null): HtmlString
    {
        return new HtmlString(implode('', array_map(fn (array $part) => $part['url'] === null
            ? e($part['text'])
            : '<a href="'.e($part['url']).'" target="_blank" rel="noopener noreferrer" '.$attributes.'>'.e($part['text']).'</a>',
            self::parts($text, $limit))));
    }

    /** Satzzeichen am Ende gehören nicht zur Adresse, schließende Klammern nur mit öffnender. */
    private static function withoutPunctuation(string $address): string
    {
        do {
            $before = $address;
            $address = (string) preg_replace('/[.,;:!?\'*…]+$/u', '', $address);

            foreach (['(' => ')', '[' => ']'] as $open => $close) {
                if (str_ends_with($address, $close) && substr_count($address, $close) > substr_count($address, $open)) {
                    $address = substr($address, 0, -1);
                }
            }
        } while ($address !== $before);

        return $address;
    }

    /**
     * @param  list<array{text: string, url: string|null}>  $parts
     * @return list<array{text: string, url: string|null}>
     */
    private static function limit(array $parts, int $limit): array
    {
        $result = [];

        foreach ($parts as $part) {
            $length = mb_strlen($part['text']);

            if ($length > $limit) {
                $result[] = ['text' => ($part['url'] === null ? self::cut($part['text'], $limit, $result === []) : '').'...', 'url' => null];

                break;
            }

            $result[] = $part;
            $limit -= $length;
        }

        return $result;
    }

    /** Kürzt nach einem ganzen Wort. Mitten im Wort nur, wenn sonst nichts übrig bliebe. */
    private static function cut(string $text, int $limit, bool $start): string
    {
        $cut = mb_substr($text, 0, $limit);
        $words = preg_match('/^\s/u', mb_substr($text, $limit, 1)) ? $cut : (string) preg_replace('/\S+$/u', '', $cut);

        if (trim($words) === '') {
            return $start ? $cut : (preg_match('/^\s/u', $text) ? ' ' : '');
        }

        return rtrim($words);
    }
}
