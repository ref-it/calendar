<?php

namespace App\Support;

enum CalendarType: string
{
    case CalDav = 'caldav';
    case Lara = 'lara';

    public function label(): string
    {
        return match ($this) {
            self::CalDav => 'Nextcloud (CalDAV)',
            self::Lara => 'Lara',
        };
    }
}
