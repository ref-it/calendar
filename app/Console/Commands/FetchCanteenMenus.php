<?php

namespace App\Console\Commands;

use App\Models\Canteen;
use App\Services\Monitors\CanteenMenu;
use Illuminate\Console\Command;
use Throwable;

class FetchCanteenMenus extends Command
{
    protected $signature = 'monitors:canteens';

    protected $description = 'Speisepläne des Tages für die Monitore abrufen';

    public function handle(CanteenMenu $menus): int
    {
        $failed = false;

        foreach (Canteen::query()->has('monitors')->get() as $canteen) {
            try {
                $menu = $menus->fetch($canteen->external_id, now());
            } catch (Throwable $e) {
                $failed = true;
                $this->error("{$canteen->name}: {$e->getMessage()}");

                continue;
            }

            $changed = $menu !== $canteen->menu || ! $canteen->menu_date?->isToday();
            $canteen->forceFill(['menu' => $menu, 'menu_date' => today(), 'fetched_at' => now()])->save();

            if ($changed) {
                $canteen->monitors->each->notify();
            }

            $this->info("{$canteen->name}: ".collect($menu)->sum(fn (array $group) => count($group['meals'])).' Essen.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
