<?php

namespace App\Support;

/**
 * Ein ausgefülltes Social-Media-Profil einer Gruppe oder eines Orts.
 */
final readonly class SocialLink
{
    public function __construct(
        public SocialPlatform $platform,
        public string $url,
    ) {}

    public function label(): string
    {
        return $this->platform->label();
    }
}
