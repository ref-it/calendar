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
                $canteen->refreshMenu($menus);
            } catch (Throwable $e) {
                $failed = true;
                $this->error("{$canteen->name}: {$e->getMessage()}");

                continue;
            }

            $this->info("{$canteen->name}: {$canteen->mealCount()} Essen.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
