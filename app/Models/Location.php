<?php

namespace App\Models;

use App\Models\Concerns\HasProfile;
use App\Services\LocationMatcher;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property list<string>|null $aliases
 * @property string|null $address
 * @property string|null $description
 * @property string|null $url
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int|null $events_count
 * @property int|null $upcoming_count
 */
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    use HasProfile;

    protected $fillable = [
        'name',
        'slug',
        'aliases',
        'address',
        'description',
        'url',
        'latitude',
        'longitude',
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'json:unicode',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Location $location) {
            if (blank($location->slug)) {
                $location->slug = static::uniqueSlug($location->name, $location->id);
            }

            $location->aliases = array_values(collect($location->aliases ?? [])
                ->map(fn (string $alias) => trim($alias))
                ->filter()
                ->unique(fn (string $alias) => mb_strtolower($alias))
                ->all());
        });

        // Änderungen an Orten wirken sich sofort auf die Zuordnung der Termine aus.
        static::saved(fn () => app(LocationMatcher::class)->rematchAll());
        static::deleted(fn () => app(LocationMatcher::class)->rematchAll());
    }

    /** Öffentliche Seite des Orts */
    public function pageUrl(): string
    {
        return route('locations.show', $this);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'ort';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * Alle Begriffe, über die ein Termin diesem Ort zugeordnet wird.
     *
     * @return list<string>
     */
    public function matchTerms(): array
    {
        return array_values(array_filter([$this->name, ...($this->aliases ?? [])]));
    }

    public function mapUrl(): ?string
    {
        if ($this->latitude !== null && $this->longitude !== null) {
            return sprintf(
                'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=17/%1$s/%2$s',
                $this->latitude,
                $this->longitude,
            );
        }

        if (filled($this->address)) {
            return 'https://www.openstreetmap.org/search?query='.rawurlencode($this->address);
        }

        return null;
    }
}
