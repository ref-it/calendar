<?php

namespace App\Support;

/**
 * Sprachen der Oberfläche, der Einbettung und der Monitore (siehe lang/).
 */
class Locale
{
    public const NAMES = ['de' => 'Deutsch', 'en' => 'English'];

    public const DEFAULT = 'de';

    public const COOKIE = 'locale';

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::NAMES);
    }
}
