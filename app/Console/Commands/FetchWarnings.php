<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Models\Warning;
use App\Services\Monitors\NinaWarnings;
use Illuminate\Console\Command;
use Throwable;

class FetchWarnings extends Command
{
    protected $signature = 'monitors:warnings';

    protected $description = 'Warnungen aus NINA für die Monitore abrufen';

    public function handle(NinaWarnings $nina): int
    {
        $failed = false;
        $regions = Monitor::query()->whereNotNull('nina_ars')->distinct()->pluck('nina_ars');

        Warning::query()->whereNotIn('ars', $regions)->delete();

        foreach ($regions as $ars) {
            try {
                $warnings = $nina->fetch($ars);
            } catch (Throwable $e) {
                $failed = true;
                $this->error("{$ars}: {$e->getMessage()}");

                continue;
            }

            $before = $this->snapshot($ars);

            Warning::query()->where('ars', $ars)->whereNotIn('identifier', array_column($warnings, 'identifier'))->delete();
            foreach ($warnings as $warning) {
                Warning::updateOrCreate(['ars' => $ars, 'identifier' => $warning['identifier']], $warning);
            }

            if ($before !== $this->snapshot($ars)) {
                Monitor::notifyAll(Monitor::query()->where('nina_ars', $ars));
            }

            $this->info("{$ars}: ".count($warnings).' Warnungen.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function snapshot(string $ars): array
    {
        return Warning::query()->where('ars', $ars)->orderBy('identifier')
            ->get(['identifier', 'severity', 'title', 'description', 'onset', 'expires'])->toArray();
    }
}
