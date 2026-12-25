<?php

namespace App\Models;

use App\Models\Concerns\HasOidcGroups;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Getränke- oder Speisekarte der Bar. Monitore zeigen sie, solange ein
 * Termin läuft, dem sie zugeordnet ist.
 *
 * @property int $id
 * @property string $name
 * @property string|null $icon
 * @property string $currency
 * @property list<array{name: string, size?: string, price: string, size2?: string, price2?: string, special?: bool, disabled?: bool}> $products
 * @property-read Collection<int, Event> $events
 */
class Menu extends Model
{
    use HasOidcGroups;

    protected $fillable = ['name', 'icon', 'currency', 'products'];

    protected function casts(): array
    {
        return [
            'products' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Monitor::notifyAll(Monitor::showing('menus')));
        static::deleted(fn () => Monitor::notifyAll(Monitor::showing('menus')));
    }

    /**
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class);
    }

    /**
     * @return list<array{name: string, size: string|null, price: string, size2: string|null, price2: string|null, special: bool}>
     */
    public function visibleProducts(): array
    {
        return array_values(array_map(fn (array $product) => [
            'name' => $product['name'],
            'size' => ($product['size'] ?? '') !== '' ? $product['size'] : null,
            'price' => $product['price'],
            'size2' => ($product['size2'] ?? '') !== '' ? $product['size2'] : null,
            'price2' => ($product['price2'] ?? '') !== '' ? $product['price2'] : null,
            'special' => (bool) ($product['special'] ?? false),
        ], array_filter($this->products, fn (array $product) => ! ($product['disabled'] ?? false))));
    }
}
