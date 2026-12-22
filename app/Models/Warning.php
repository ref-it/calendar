<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aktuelle Warnung aus NINA für einen Landkreis (monitors:warnings).
 *
 * @property int $id
 * @property string $ars
 * @property string $identifier
 * @property string|null $severity
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $onset
 * @property Carbon|null $expires
 */
class Warning extends Model
{
    protected $fillable = ['ars', 'identifier', 'severity', 'title', 'description', 'onset', 'expires'];

    protected function casts(): array
    {
        return ['onset' => 'datetime', 'expires' => 'datetime'];
    }

    /**
     * @param  Builder<Warning>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires')->orWhere('expires', '>', now()));
    }
}
