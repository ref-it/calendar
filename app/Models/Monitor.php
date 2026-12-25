<?php

namespace App\Models;

use App\Events\MonitorUpdated;
use App\Models\Concerns\HasOidcGroups;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Bildschirm mit wechselnden Folien (Termine, Wetter, Mensa, Bilder und
 * Videos, Warnungen). Die Anzeige ist über eine geheime Adresse erreichbar.
 *
 * @property int $id
 * @property string $name
 * @property string $token
 * @property list<string> $slides
 * @property int $slide_duration
 * @property string $theme
 * @property string $locale
 * @property list<int>|null $group_ids
 * @property list<int>|null $location_ids
 * @property list<int>|null $tag_ids
 * @property list<int>|null $bar_group_ids
 * @property list<int>|null $bar_location_ids
 * @property list<string>|null $closed_messages
 * @property int $event_days
 * @property int $event_limit
 * @property string|null $dwd_station_id
 * @property string|null $nina_ars
 * @property Carbon|null $last_seen_at
 * @property-read Collection<int, Canteen> $canteens
 * @property-read Collection<int, Slide> $mediaSlides
 */
class Monitor extends Model
{
    use HasOidcGroups;

    public const SLIDES = [
        'events' => 'Einzelne Termine',
        'weather' => 'Wetter der nächsten Stunden',
        'forecast' => 'Wetter der nächsten Tage',
        'canteen' => 'Mensa',
        'happy_hours' => 'Happy Hours',
        'menus' => 'Getränkekarten',
        'last_round' => 'Letzte Runde',
        'closing' => 'Wir schließen in Kürze',
        'closed' => 'Wir haben geschlossen',
        'media' => 'Bilder und Videos',
    ];

    public const THEMES = ['dark' => 'Dunkel', 'light' => 'Hell'];

    public const LOCALES = ['de' => 'Deutsch', 'en' => 'English'];

    protected $fillable = [
        'name', 'slides', 'slide_duration', 'theme', 'locale', 'group_ids', 'location_ids', 'tag_ids',
        'bar_group_ids', 'bar_location_ids', 'closed_messages', 'event_days', 'event_limit', 'dwd_station_id', 'nina_ars',
    ];

    protected $attributes = ['locale' => 'de'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'slides' => 'array',
            'group_ids' => 'array',
            'location_ids' => 'array',
            'tag_ids' => 'array',
            'bar_group_ids' => 'array',
            'bar_location_ids' => 'array',
            'closed_messages' => 'array',
            'last_seen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Monitor $monitor) {
            $monitor->token ??= self::newToken();
        });

        static::saved(fn (Monitor $monitor) => $monitor->notify());
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /**
     * @return BelongsToMany<Canteen, $this>
     */
    public function canteens(): BelongsToMany
    {
        return $this->belongsToMany(Canteen::class);
    }

    /**
     * @return BelongsToMany<Slide, $this>
     */
    public function mediaSlides(): BelongsToMany
    {
        return $this->belongsToMany(Slide::class);
    }

    /**
     * @return list<string>
     */
    public function closedMessages(): array
    {
        return $this->closed_messages ?? self::defaultClosedMessages($this->locale);
    }

    /**
     * Sprüche für „Wir haben geschlossen“, solange am Monitor keine eigenen hinterlegt sind.
     *
     * @return list<string>
     */
    public static function defaultClosedMessages(string $locale): array
    {
        /** @var list<string> */
        return trans('monitor.closed_messages', [], self::supportedLocale($locale));
    }

    public static function supportedLocale(string $locale): string
    {
        return array_key_exists($locale, self::LOCALES) ? $locale : 'de';
    }

    /**
     * @return array<string, string>
     */
    public function translations(): array
    {
        /** @var array<string, mixed> $lines */
        $lines = trans('monitor', [], self::supportedLocale($this->locale));

        return array_filter($lines, 'is_string');
    }

    public function shows(string $slide): bool
    {
        return in_array($slide, $this->slides, true);
    }

    /**
     * @param  Builder<Monitor>  $query
     */
    public function scopeShowing(Builder $query, string $slide): void
    {
        $query->whereJsonContains('slides', $slide);
    }

    public function url(): string
    {
        return route('monitors.show', $this);
    }

    public function channel(): string
    {
        return 'monitor.'.substr(hash_hmac('sha256', $this->token, (string) config('app.key')), 0, 32);
    }

    public function notify(): void
    {
        rescue(fn () => MonitorUpdated::dispatch($this));
    }

    /**
     * @param  Builder<Monitor>|null  $query
     */
    public static function notifyAll(?Builder $query = null): void
    {
        ($query ?? self::query())->get()->each->notify();
    }

    /**
     * @return Builder<Event>
     */
    public function events(): Builder
    {
        return Event::query()
            ->with(['group', 'location'])
            ->upcoming()
            ->where('starts_at', '<', now()->addDays($this->event_days)->endOfDay())
            ->whereHas('group', fn ($q) => $q->public()->when($this->group_ids, fn ($q, $ids) => $q->whereIn('id', $ids)))
            ->when($this->location_ids, fn ($q, $ids) => $q->whereIn('location_id', $ids))
            ->when($this->tag_ids, fn ($q, $ids) => $q->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $ids)))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit($this->event_limit);
    }

    /**
     * Happy Hours, die noch nicht vorbei sind und morgen spätestens beginnen.
     *
     * @return Builder<HappyHour>
     */
    public function happyHours(): Builder
    {
        return HappyHour::query()
            ->with('event.group')
            ->notOver()
            ->where('starts_at', '<', now()->addDay()->endOfDay())
            ->whereHas('event', fn ($q) => $this->barEvents($q))
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /**
     * Termine mit Getränkekarte, die noch nicht vorbei sind und morgen
     * spätestens beginnen.
     *
     * @return Builder<Event>
     */
    public function menuEvents(): Builder
    {
        return $this->barEvents(Event::query())
            ->with(['group', 'menus'])
            ->whereHas('menus')
            ->where('all_day', false)
            ->where('ends_at', '>', now())
            ->where('starts_at', '<', now()->addDay()->endOfDay())
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /**
     * Termine mit angekündigter letzter Runde, die noch bevorsteht oder läuft.
     *
     * @return Builder<Event>
     */
    public function lastRounds(): Builder
    {
        return $this->barEvents(Event::query())
            ->with('group')
            ->where('last_round', true)
            ->where('all_day', false)
            ->where('ends_at', '>', now()->addMinutes(Event::LAST_ORDERS))
            ->where('ends_at', '<', now()->addDay()->endOfDay())
            ->orderBy('ends_at')
            ->orderBy('id');
    }

    /**
     * Termine mit angekündigter Schließung, die noch nicht länger als
     * {@see Event::CLOSED_FOR} Minuten vorbei sind.
     *
     * @return Builder<Event>
     */
    public function closings(): Builder
    {
        return $this->barEvents(Event::query())
            ->with('group')
            ->where('closing', true)
            ->where('all_day', false)
            ->where('ends_at', '>', now()->subMinutes(Event::CLOSED_FOR))
            ->where('ends_at', '<', now()->addDay()->endOfDay())
            ->orderBy('ends_at')
            ->orderBy('id');
    }

    /**
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function barEvents(Builder $query): Builder
    {
        return $query->notCancelled()
            ->whereHas('group', fn ($q) => $q->public()->when($this->bar_group_ids, fn ($q, $ids) => $q->whereIn('id', $ids)))
            ->when($this->bar_location_ids, fn ($q, $ids) => $q->whereIn('location_id', $ids));
    }
}
