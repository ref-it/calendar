<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Impressum, Datenschutzerklärung oder Erklärung zur Barrierefreiheit (Markdown).
 *
 * @property int $id
 * @property string $type
 * @property string|null $content
 * @property Carbon|null $updated_at
 */
class LegalText extends Model
{
    /** Typ => [Titel, Pfad der öffentlichen Seite] */
    public const TYPES = [
        'imprint' => ['Impressum', 'imprint'],
        'privacy' => ['Datenschutzerklärung', 'privacy'],
        'accessibility' => ['Erklärung zur Barrierefreiheit', 'accessibility'],
    ];

    protected $fillable = ['type', 'content'];

    public static function title(string $type): string
    {
        return self::TYPES[$type][0];
    }

    public static function typeForPath(string $path): ?string
    {
        foreach (self::TYPES as $type => [, $slug]) {
            if ($slug === $path) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Einträge des Info-Menüs: eigene Seiten, sofern ein Text gepflegt ist.
     *
     * @return list<array{label: string, url: string}>
     */
    public static function menu(): array
    {
        return once(function () {
            $filled = static::query()->whereNotNull('content')->where('content', '!=', '')->pluck('type')->all();
            $links = [];

            foreach (self::TYPES as $type => [$label, $slug]) {
                if (in_array($type, $filled, true)) {
                    $links[] = ['label' => $label, 'url' => route('legal', $slug)];
                }
            }

            return $links;
        });
    }

    /**
     * Markdown als HTML; HTML im Text wird nicht übernommen, unsichere Links entfernt.
     */
    public function html(): string
    {
        return Str::markdown((string) $this->content, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            // einfache Zeilenumbrüche bleiben erhalten, z. B. in Adressen
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }
}
