<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Models\WeatherForecast;
use App\Services\Monitors\DwdWeather;
use Illuminate\Console\Command;
use Throwable;

class FetchWeather extends Command
{
    protected $signature = 'monitors:weather';

    protected $description = 'Wettervorhersagen des DWD für die Monitore abrufen';

    public function handle(DwdWeather $weather): int
    {
        $failed = false;

        foreach (Monitor::query()->whereNotNull('dwd_station_id')->distinct()->pluck('dwd_station_id') as $station) {
            try {
                $data = $weather->fetch($station);
            } catch (Throwable $e) {
                $failed = true;
                $this->error("{$station}: {$e->getMessage()}");

                continue;
            }

            if ($data === null) {
                $this->warn("{$station}: keine Vorhersage erhalten.");

                continue;
            }

            WeatherForecast::updateOrCreate(['station_id' => $station], ['data' => $data, 'fetched_at' => now()]);
            Monitor::notifyAll(Monitor::query()->where('dwd_station_id', $station));
            $this->info("{$station}: Vorhersage aktualisiert.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
