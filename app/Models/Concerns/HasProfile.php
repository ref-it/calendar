<?php

namespace App\Models\Concerns;

use App\Support\SocialLink;
use App\Support\SocialPlatform;
use Illuminate\Support\Facades\Storage;

/**
 * Angaben für die öffentliche Seite einer Gruppe oder eines Orts: Logo
 * (auf der Disk "public"), Website (Spalte url) und Social-Media-Links.
 *
 * @property string|null $url
 * @property string|null $logo_path
 * @property array<string, string>|null $social_links Plattform (SocialPlatform) => Adresse
 */
trait HasProfile
{
    public const LOGO_DISK = 'public';

    public const LOGO_DIRECTORY = 'logos';

    public function initializeHasProfile(): void
    {
        $this->mergeFillable(['url', 'logo_path', 'social_links']);
        $this->mergeCasts(['social_links' => 'json:unicode']);
    }

    public static function bootHasProfile(): void
    {
        static::updated(function (self $model) {
            $old = $model->getOriginal('logo_path');
            if ($model->wasChanged('logo_path') && is_string($old) && $old !== '') {
                Storage::disk(self::LOGO_DISK)->delete($old);
            }
        });

        static::deleted(function (self $model) {
            if (filled($model->logo_path)) {
                Storage::disk(self::LOGO_DISK)->delete($model->logo_path);
            }
        });
    }

    public function logoUrl(): ?string
    {
        return filled($this->logo_path) ? Storage::disk(self::LOGO_DISK)->url($this->logo_path) : null;
    }

    /**
     * Ausgefüllte Profile in der Reihenfolge der Plattformen.
     *
     * @return list<SocialLink>
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (SocialPlatform::cases() as $platform) {
            $url = $this->social_links[$platform->value] ?? null;
            if (is_string($url) && $url !== '') {
                $links[] = new SocialLink($platform, $url);
            }
        }

        return $links;
    }
}
