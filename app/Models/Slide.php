<?php

namespace App\Models;

use App\Models\Concerns\HasOidcGroups;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Bild- oder Video-Folie für Monitore. Eine Folie kann mehrere Dateien für
 * verschiedene Seitenverhältnisse haben; die Anzeige wählt die passendste.
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property int|null $duration
 * @property string $background
 * @property bool $is_enabled
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property list<int>|null $weekdays
 * @property string|null $start_time
 * @property string|null $end_time
 * @property-read Collection<int, SlideSource> $sources
 * @property-read Collection<int, Monitor> $monitors
 */
class Slide extends Model
{
    use HasOidcGroups;

    public const TYPES = ['image' => 'Bild', 'video' => 'Video'];

    public const DISK = 'public';

    protected $fillable = [
        'name', 'type', 'duration', 'background', 'is_enabled',
        'starts_on', 'ends_on', 'weekdays', 'start_time', 'end_time',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'weekdays' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (Slide $slide) => $slide->sources->each->delete());
        static::saved(fn (Slide $slide) => $slide->notifyMonitors());
        static::deleted(fn (Slide $slide) => $slide->notifyMonitors());
    }

    /**
     * @return HasMany<SlideSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(SlideSource::class);
    }

    /**
     * @return BelongsToMany<Monitor, $this>
     */
    public function monitors(): BelongsToMany
    {
        return $this->belongsToMany(Monitor::class);
    }

    /**
     * Aktivierte Folien im Zeitraum; Wochentage und Tageszeit prüft die Anzeige.
     *
     * @param  Builder<Slide>  $query
     */
    public function scopeShownOn(Builder $query, Carbon $day): void
    {
        $query->where('is_enabled', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $day))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));
    }

    public function notifyMonitors(): void
    {
        $this->monitors()->get()->each->notify();
    }

    /**
     * @return array<string, mixed>
     */
    public function toDisplay(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'duration' => $this->duration,
            'background' => $this->background,
            'weekdays' => $this->weekdays,
            'start' => $this->start_time ? substr($this->start_time, 0, 5) : null,
            'end' => $this->end_time ? substr($this->end_time, 0, 5) : null,
            'sources' => $this->sources->map(fn (SlideSource $source) => [
                'url' => Storage::disk(self::DISK)->url($source->path),
                'type' => $source->mime_type,
                'width' => $source->width,
                'height' => $source->height,
            ])->values()->all(),
        ];
    }
}
