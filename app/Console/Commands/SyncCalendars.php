<?php

namespace App\Console\Commands;

use App\Models\Group;
use App\Models\Monitor;
use App\Services\CalDav\CalDavException;
use App\Services\CalendarSync;
use Illuminate\Console\Command;

class SyncCalendars extends Command
{
    protected $signature = 'calendar:sync {group? : Slug oder ID einer Gruppe (Standard: alle)}';

    protected $description = 'Veranstaltungen aus den verknüpften CalDAV-Kalendern abrufen';

    public function handle(CalendarSync $sync): int
    {
        $groups = Group::query()
            ->whereNotNull('caldav_url')
            ->when($this->argument('group'), fn ($q, $g) => $q->where(fn ($q) => $q
                ->where('slug', $g)
                // Nur numerische Werte mit der ID vergleichen (PostgreSQL vergleicht typstreng).
                ->when(ctype_digit((string) $g), fn ($q) => $q->orWhere('id', (int) $g))))
            ->ordered()
            ->get();

        if ($groups->isEmpty()) {
            $this->warn('Keine Gruppe mit verknüpftem Kalender gefunden.');

            return self::SUCCESS;
        }

        $failed = false;

        foreach ($groups as $group) {
            try {
                $count = $sync->sync($group);
                $this->info("{$group->name}: {$count} Veranstaltungen synchronisiert.");
            } catch (CalDavException $e) {
                $failed = true;
                $this->error("{$group->name}: {$e->getMessage()}");
            }
        }

        Monitor::notifyAll();

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
