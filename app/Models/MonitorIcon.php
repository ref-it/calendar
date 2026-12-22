<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Font-Awesome-Icon für Termine, deren Titel oder Tags eines der Stichwörter enthalten.
 *
 * @property string $keywords
 * @property string $icon
 * @property int $sort_order
 */
class MonitorIcon extends Model
{
    protected $fillable = ['keywords', 'icon', 'sort_order'];

    protected static function booted(): void
    {
        static::saved(fn () => Monitor::notifyAll());
        static::deleted(fn () => Monitor::notifyAll());
    }

    /**
     * @param  Builder<MonitorIcon>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @param  Collection<int, self>  $rules
     * @param  list<string>  $texts
     */
    public static function match(Collection $rules, array $texts): ?string
    {
        foreach ($rules as $rule) {
            foreach ($rule->keywordList() as $keyword) {
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'/iu';

                foreach ($texts as $text) {
                    if (preg_match($pattern, $text)) {
                        return $rule->icon;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function keywordList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->keywords))));
    }
}
