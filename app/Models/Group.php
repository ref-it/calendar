<?php

namespace App\Models;

use App\Models\Concerns\HasOidcGroups;
use App\Models\Concerns\HasProfile;
use App\Support\CalendarType;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $color
 * @property CalendarType $calendar_type
 * @property string|null $caldav_url
 * @property string|null $caldav_username
 * @property string|null $caldav_password
 * @property list<string>|null $lara_urls
 * @property bool $is_public
 * @property int $sort_order
 * @property Carbon|null $last_synced_at
 * @property string|null $last_sync_error
 * @property int|null $events_count
 * @property int|null $upcoming_count
 */
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    use HasOidcGroups;
    use HasProfile;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'color',
        'calendar_type',
        'caldav_url',
        'caldav_username',
        'caldav_password',
        'lara_urls',
        'is_public',
        'sort_order',
        'last_synced_at',
        'last_sync_error',
    ];

    protected $attributes = [
        'calendar_type' => CalendarType::CalDav->value,
    ];

    protected $hidden = [
        'caldav_password',
    ];

    protected function casts(): array
    {
        return [
            'calendar_type' => CalendarType::class,
            'caldav_password' => 'encrypted',
            'lara_urls' => 'array',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Group $group) {
            if (blank($group->slug)) {
                $group->slug = static::uniqueSlug($group->name, $group->id);
            }
        });
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'gruppe';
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
     * @param  Builder<Group>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_public', true);
    }

    /**
     * @param  Builder<Group>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /** Öffentliche Seite der Gruppe */
    public function pageUrl(): string
    {
        return route('groups.show', $this);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return list<string>
     */
    public function calendarUrls(): array
    {
        return match ($this->calendar_type) {
            CalendarType::CalDav => filled($this->caldav_url) ? [$this->caldav_url] : [],
            CalendarType::Lara => $this->lara_urls ?? [],
        };
    }

    /**
     * Gruppen mit verknüpftem Kalender.
     *
     * @param  Builder<Group>  $query
     */
    public function scopeWithCalendar(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNotNull('caldav_url')->orWhereNotNull('lara_urls'));
    }

    public function hasCalendar(): bool
    {
        return $this->calendarUrls() !== [];
    }
}
