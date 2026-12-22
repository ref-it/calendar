<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Vergünstigtes Getränk während eines Termins.
 *
 * @property int $id
 * @property int $event_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $drink
 * @property string $price
 * @property string|null $info
 * @property-read Event $event
 */
class HappyHour extends Model
{
    protected $fillable = ['starts_at', 'ends_at', 'drink', 'price', 'info'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Monitor::notifyAll(Monitor::showing('happy_hours')));
        static::deleted(fn () => Monitor::notifyAll(Monitor::showing('happy_hours')));
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @param  Builder<HappyHour>  $query
     */
    public function scopeNotOver(Builder $query): void
    {
        $query->where('ends_at', '>', now());
    }
}
