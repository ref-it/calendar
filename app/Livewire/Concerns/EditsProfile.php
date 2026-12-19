<?php

namespace App\Livewire\Concerns;

use App\Models\Group;
use App\Models\Location;
use App\Support\SocialPlatform;
use Closure;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Formularfelder für die öffentliche Seite einer Gruppe oder eines Orts:
 * Logo-Upload und je ein Feld pro Social-Media-Plattform
 * (siehe App\Models\Concerns\HasProfile und App\Support\SocialPlatform).
 */
trait EditsProfile
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $logo = null;

    /** Adresse des gespeicherten Logos */
    public ?string $currentLogo = null;

    public bool $removeLogo = false;

    /** @var array<string, string|null> Plattform => Adresse oder Name */
    public array $social_links = [];

    /**
     * @return array<string, mixed>
     */
    protected function profileRules(): array
    {
        $rules = [
            // SVG bewusst nicht: es kann Skripte enthalten und wird von dieser Domain ausgeliefert
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:2048'],
            'social_links' => ['array'],
        ];

        foreach (SocialPlatform::cases() as $platform) {
            $rules["social_links.{$platform->value}"] = ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($platform) {
                if (is_string($value) && trim($value) !== '' && $platform->normalize($value) === null) {
                    $fail($platform->isDecentralised()
                        ? __('Bitte die Adresse des Profils (https://…) oder das Handle (@name@instanz) angeben.')
                        : __('Bitte die Adresse des Profils auf :platform oder nur den Namen angeben.', ['platform' => $platform->name]));
                }
            }];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function profileAttributes(): array
    {
        $attributes = ['logo' => 'Logo'];

        foreach (SocialPlatform::cases() as $platform) {
            $attributes["social_links.{$platform->value}"] = $platform->label();
        }

        return $attributes;
    }

    protected function fillProfile(Group|Location $model): void
    {
        $this->currentLogo = $model->logoUrl();
        $this->social_links = $model->social_links ?? [];
    }

    /**
     * Übernimmt Logo und Social-Media-Links in das (noch zu speichernde) Modell.
     * Ein ersetztes oder entferntes Logo löscht das Modell beim Speichern selbst.
     */
    protected function applyProfile(Group|Location $model): void
    {
        $links = [];

        foreach (SocialPlatform::cases() as $platform) {
            $url = $platform->normalize((string) ($this->social_links[$platform->value] ?? ''));
            if ($url !== null) {
                $links[$platform->value] = $url;
            }
        }

        $model->social_links = $links ?: null;

        if ($this->logo) {
            $model->logo_path = $this->logo->store($model::LOGO_DIRECTORY, $model::LOGO_DISK) ?: $model->logo_path;
        } elseif ($this->removeLogo) {
            $model->logo_path = null;
        }
    }

    protected function resetProfile(): void
    {
        $this->reset(['logo', 'currentLogo', 'removeLogo', 'social_links']);
    }
}
