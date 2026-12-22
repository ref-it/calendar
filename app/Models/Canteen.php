<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Mensa des Studierendenwerks Thüringen; der Speiseplan des Tages wird
 * regelmäßig abgerufen (monitors:canteens).
 *
 * @property int $id
 * @property string $name
 * @property int $external_id
 * @property list<array{title: string, meals: list<array<string, mixed>>}>|null $menu
 * @property Carbon|null $menu_date
 * @property Carbon|null $fetched_at
 */
class Canteen extends Model
{
    protected $fillable = ['name', 'external_id'];

    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'menu' => 'array',
            'menu_date' => 'date',
            'fetched_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Monitor, $this>
     */
    public function monitors(): BelongsToMany
    {
        return $this->belongsToMany(Monitor::class);
    }

    /**
     * @return list<array{title: string, meals: list<array<string, mixed>>}>|null
     */
    public function todaysMenu(): ?array
    {
        return $this->menu_date?->isToday() ? $this->menu : null;
    }
}
