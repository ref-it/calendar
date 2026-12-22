<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Zuletzt abgerufene Vorhersage einer DWD-Station (monitors:weather).
 *
 * @property string $station_id
 * @property array<string, mixed> $data
 * @property Carbon $fetched_at
 */
class WeatherForecast extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'station_id';

    protected $keyType = 'string';

    protected $fillable = ['station_id', 'data', 'fetched_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'fetched_at' => 'datetime'];
    }
}
