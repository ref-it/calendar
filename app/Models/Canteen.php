<?php

namespace App\Models;

use App\Services\Monitors\CanteenMenu;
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
 * @property int|null $english_external_id
 * @property list<array{title: string, meals: list<array<string, mixed>>}>|null $menu
 * @property list<array{title: string, meals: list<array<string, mixed>>}>|null $english_menu
 * @property Carbon|null $menu_date
 * @property Carbon|null $fetched_at
 */
class Canteen extends Model
{
    protected $fillable = ['name', 'external_id', 'english_external_id'];

    protected function casts(): array
    {
        return [
            'external_id' => 'integer',
            'english_external_id' => 'integer',
            'menu' => 'array',
            'english_menu' => 'array',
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
     * Ohne englischen Speiseplan wird auch auf englischen Monitoren der deutsche gezeigt.
     *
     * @return list<array{title: string, meals: list<array<string, mixed>>}>|null
     */
    public function todaysMenu(string $locale = 'de'): ?array
    {
        if (! $this->menu_date?->isToday()) {
            return null;
        }

        return $locale === 'en' && $this->english_menu !== null ? $this->english_menu : $this->menu;
    }

    /**
     * Ruft die Speisepläne des Tages ab und benachrichtigt die Monitore, wenn
     * sich etwas geändert hat.
     */
    public function refreshMenu(CanteenMenu $menus): void
    {
        $menu = $menus->fetch($this->external_id, now());
        $english = $this->english_external_id ? $menus->fetch($this->english_external_id, now()) : null;

        $changed = $menu !== $this->menu || $english !== $this->english_menu || ! $this->menu_date?->isToday();
        $this->forceFill(['menu' => $menu, 'english_menu' => $english, 'menu_date' => today(), 'fetched_at' => now()])->save();

        if ($changed) {
            $this->monitors->each->notify();
        }
    }

    public function mealCount(): int
    {
        return collect($this->todaysMenu() ?? [])->sum(fn (array $group) => count($group['meals']));
    }
}
