<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Tag eines Termins. Wird beim Abruf aus den iCalendar-Kategorien (CATEGORIES)
 * übernommen und automatisch angelegt.
 */
/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_visible
 * @property int|null $events_count
 * @property int|null $upcoming_count
 */
class Tag extends Model
{
    protected $fillable = ['name', 'slug', 'is_visible'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean'];
    }

    public static function slugFor(string $name): string
    {
        return Str::slug($name) ?: substr(sha1(mb_strtolower($name)), 0, 12);
    }

    /**
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class);
    }

    /**
     * @param  Builder<Tag>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }
}
