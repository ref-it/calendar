<?php

namespace App\Support;

/**
 * Prüft Adressen aus fremden Quellen (z. B. URL eines Termins aus dem Kalender),
 * bevor sie als Link erscheinen. Nur http und https: filter_var allein lässt
 * etwa javascript://example.org/%0Aalert(1) durch.
 */
final class WebUrl
{
    public const MAX_LENGTH = 2048;

    public static function sanitize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || strlen($value) > self::MAX_LENGTH || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }
}
