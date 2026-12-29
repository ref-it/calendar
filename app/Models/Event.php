<?php

namespace App\Models;

use App\Services\LocationMatcher;
use App\Support\WebUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int|null $location_id
 * @property string $uid
 * @property string $instance_key
 * @property string $title
 * @property string|null $description
 * @property string|null $location_raw
 * @property string|null $url
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property bool $all_day
 * @property string|null $status
 * @property string|null $recurrence
 * @property bool $last_round
 * @property bool $closing
 * @property Carbon|null $updated_at
 * @property-read Group $group
 * @property-read Location|null $location
 * @property-read Collection<int, Tag> $tags
 * @property-read Collection<int, HappyHour> $happyHours
 * @property-read Collection<int, Menu> $menus
 */
class Event extends Model
{
    protected $fillable = [
        'group_id',
        'location_id',
        'uid',
        'instance_key',
        'title',
        'description',
        'location_raw',
        'url',
        'starts_at',
        'ends_at',
        'all_day',
        'status',
        'recurrence',
        'last_round',
        'closing',
    ];

    /**
     * Link des Termins, nur mit http(s) (auch für vor der Prüfung gespeicherte Daten).
     */
    public function link(): ?string
    {
        return WebUrl::sanitize($this->url);
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'all_day' => 'boolean',
            'last_round' => 'boolean',
            'closing' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Ortsangabe automatisch zuordnen, sofern kein Ort ausdrücklich gesetzt wurde.
        // (Die Synchronisation ordnet per Upsert gesammelt zu und umgeht dies.)
        static::saving(function (Event $event) {
            if ($event->isDirty('location_raw') && ! $event->isDirty('location_id')) {
                $event->location_id = app(LocationMatcher::class)->match($event->location_raw);
            }
        });
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /**
     * @return BelongsToMany<Menu, $this>
     */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class);
    }

    /**
     * @return HasMany<HappyHour, $this>
     */
    public function happyHours(): HasMany
    {
        return $this->hasMany(HappyHour::class);
    }

    /**
     * Termine, die sich mit dem Zeitraum [$from, $to) überschneiden.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeBetween(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->where('starts_at', '<', $to)
            ->where(function (Builder $q) use ($from) {
                $q->where('ends_at', '>', $from)
                    ->orWhere(fn (Builder $q) => $q->whereNull('ends_at')->where('starts_at', '>=', $from));
            });
    }

    public const STATUS_CANCELLED = 'CANCELLED';

    /** Die letzte Runde beginnt so viele Minuten vor dem Ende. */
    public const LAST_ROUND = 30;

    /** Bestellschluss so viele Minuten vor dem Ende, ab dann „Wir schließen in Kürze“. */
    public const LAST_ORDERS = 15;

    /** „Wir haben geschlossen“ so viele Minuten nach dem Ende. */
    public const CLOSED_FOR = 30;

    /** Öffentliche Seite des Termins */
    public function pageUrl(): string
    {
        return route('events.show', $this);
    }

    /**
     * Tag oder Uhrzeit für Listen und die Terminseite, das Datum des Beginns
     * steht daneben: „Mo, 19:30 bis 21:30 Uhr“, „Mo, ganztägig“,
     * „Fr, 18. bis So, 20. Dezember“. $withDate ergänzt das Datum des Beginns.
     */
    public function timeLabel(bool $withDate = false): string
    {
        $format = fn (string $key, Carbon $date) => $date->isoFormat(__("formats.{$key}"));
        $start = $this->starts_at;
        // ganztägige Termine enden am Folgetag um 0 Uhr
        $end = $this->all_day ? $this->ends_at?->copy()->subDay() : $this->ends_at;
        $first = $format($withDate ? 'weekday_date' : 'weekday', $start);

        if ($this->all_day) {
            return $end === null || $end->isSameDay($start) || $end->lessThan($start)
                ? $first.', '.__('common.all_day')
                : __('formats.range', [
                    'from' => $format($start->isSameMonth($end) ? 'weekday_day' : 'weekday_date', $start),
                    'to' => $format('weekday_date', $end),
                ]);
        }

        $from = "{$first}, {$start->format('H:i')}";

        return match (true) {
            $end === null || $end->lessThanOrEqualTo($start) => __('formats.time', ['time' => $from]),
            $end->lessThanOrEqualTo($start->copy()->addDay()->setTime(6, 0)) => __('formats.time_range', ['from' => $from, 'to' => $end->format('H:i')]),
            default => __('formats.range', [
                'from' => __('formats.time', ['time' => $from]),
                'to' => __('formats.time', ['time' => $format('weekday_date', $end).', '.$end->format('H:i')]),
            ]),
        };
    }

    public function hasEndTime(): bool
    {
        return ! $this->all_day && $this->ends_at !== null;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Nicht abgesagte Termine.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeNotCancelled(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('status')->orWhere('status', '!=', self::STATUS_CANCELLED));
    }

    /**
     * Abgesagte Termine nur, solange sie nicht vorbei sind.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeWithoutPastCancelled(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->notCancelled()->orWhere(fn (Builder $q) => $q->upcoming()));
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('ends_at', '>=', now())
            ->orWhere(fn (Builder $q) => $q->whereNull('ends_at')->where('starts_at', '>=', now()->startOfDay())));
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeManageableBy(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->whereHas('group', fn (Builder $q) => $q->manageableBy($user));
        }
    }

    /**
     * Anstehende Termine öffentlicher Gruppen mit allem, was eine Liste braucht.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeUpcomingPublic(Builder $query): void
    {
        $query->upcoming()
            ->whereHas('group', fn (Builder $q) => $q->where('is_public', true))
            ->with(['group', 'location', 'tags' => fn ($q) => $q->visible()->orderBy('name')])
            ->orderBy('starts_at')
            ->orderBy('id');
    }
}
