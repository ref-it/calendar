<?php

namespace App\Support;

/**
 * Plattformen für Social-Media-Links auf den Seiten von Gruppen und Orten.
 * Die Reihenfolge der Fälle (alphabetisch) ist die Reihenfolge im Formular und auf der Seite.
 *
 * Eingabe je Feld: die Adresse des Profils oder nur der Name/das Handle,
 * z. B. "chor_berlin" (Instagram) oder "@chor@mastodon.social" (Mastodon).
 */
enum SocialPlatform: string
{
    case Bluesky = 'bluesky';
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case LinkedIn = 'linkedin';
    case Mastodon = 'mastodon';
    case PeerTube = 'peertube';
    case Pixelfed = 'pixelfed';
    case Telegram = 'telegram';
    case Threads = 'threads';
    case TikTok = 'tiktok';
    case WhatsApp = 'whatsapp';
    case X = 'x';
    case YouTube = 'youtube';

    public function label(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp-Kanal',
            self::Telegram => 'Telegram-Kanal',
            default => $this->name,
        };
    }

    /**
     * Name des Flux-Icons (Marken-Icons von Simple Icons; LinkedIn ist dort nicht enthalten).
     */
    public function icon(): string
    {
        return $this === self::LinkedIn ? 'briefcase' : 'brand-'.$this->value;
    }

    /**
     * Erlaubte Hosts (auch mit Subdomain); leer bei dezentralen Diensten,
     * deren Profile auf beliebigen Instanzen liegen.
     *
     * @return list<string>
     */
    public function hosts(): array
    {
        return match ($this) {
            self::Bluesky => ['bsky.app'],
            self::Instagram => ['instagram.com'],
            self::Facebook => ['facebook.com', 'fb.com'],
            self::YouTube => ['youtube.com', 'youtu.be'],
            self::TikTok => ['tiktok.com'],
            self::Threads => ['threads.net', 'threads.com'],
            self::X => ['x.com', 'twitter.com'],
            self::LinkedIn => ['linkedin.com'],
            self::Telegram => ['t.me', 'telegram.me'],
            self::WhatsApp => ['whatsapp.com'],
            self::Mastodon, self::PeerTube, self::Pixelfed => [],
        };
    }

    public function placeholder(): string
    {
        return match ($this) {
            self::Mastodon => '@name@instanz.social',
            self::Bluesky => 'name.bsky.social',
            self::PeerTube => 'https://instanz.example/c/name',
            self::Pixelfed => '@name@pixelfed.social',
            self::LinkedIn => 'https://www.linkedin.com/company/…',
            self::WhatsApp => 'https://whatsapp.com/channel/…',
            default => 'name',
        };
    }

    public function isDecentralised(): bool
    {
        return $this->hosts() === [];
    }

    /**
     * Macht aus der Eingabe eine Profiladresse; null, wenn sie nicht passt.
     */
    public function normalize(string $input): ?string
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $input)) {
            return $this->acceptsUrl($input) ? $input : null;
        }

        // Fediverse-Handle @name@instanz
        if ($this->isDecentralised()) {
            if (! preg_match('/^@?([\w.-]+)@([a-z0-9.-]+\.[a-z]{2,})$/iu', $input, $m)) {
                return null;
            }

            return match ($this) {
                self::Pixelfed => "https://{$m[2]}/{$m[1]}",
                self::PeerTube => "https://{$m[2]}/a/{$m[1]}",
                default => "https://{$m[2]}/@{$m[1]}",
            };
        }

        // Nur der Name bei zentralen Plattformen
        $name = ltrim($input, '@');
        $pattern = $this === self::Bluesky ? '/^[a-z0-9.-]+$/i' : '/^[\w.-]+$/u';
        if (! preg_match($pattern, $name)) {
            return null;
        }

        return match ($this) {
            self::Bluesky => 'https://bsky.app/profile/'.(str_contains($name, '.') ? $name : $name.'.bsky.social'),
            self::Instagram => "https://www.instagram.com/{$name}",
            self::Facebook => "https://www.facebook.com/{$name}",
            self::YouTube => "https://www.youtube.com/@{$name}",
            self::TikTok => "https://www.tiktok.com/@{$name}",
            self::Threads => "https://www.threads.net/@{$name}",
            self::X => "https://x.com/{$name}",
            self::Telegram => "https://t.me/{$name}",
            // LinkedIn (Person oder Organisation) und WhatsApp-Kanäle nur als Adresse
            default => null,
        };
    }

    private function acceptsUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if (! filter_var($url, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if ($this->isDecentralised()) {
            return true;
        }

        foreach ($this->hosts() as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Plattform zu einer Adresse (für die Übernahme alter Linklisten).
     */
    public static function detect(string $url): ?self
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        foreach (self::cases() as $platform) {
            if (! $platform->isDecentralised() && $platform->acceptsUrl($url)) {
                return $platform;
            }
        }

        if ($host === 'pixelfed.social') {
            return self::Pixelfed;
        }

        return preg_match('#^/@[\w.-]+/?$#u', (string) parse_url($url, PHP_URL_PATH)) ? self::Mastodon : null;
    }
}
