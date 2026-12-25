<?php

namespace App\Livewire\Concerns;

use App\Models\Group;
use App\Models\User;
use App\Services\CalDav\CalDavException;
use App\Services\CalendarSync;
use Flux\Flux;

trait SyncsGroups
{
    public function syncGroup(int $groupId): void
    {
        $user = auth()->user();
        $group = Group::manageableBy($user instanceof User ? $user : abort(403))->findOrFail($groupId);

        try {
            $count = app(CalendarSync::class)->sync($group);
            Flux::toast(
                text: trans_choice(':count Termin übernommen.|:count Termine übernommen.', $count),
                heading: $group->name,
                variant: 'success',
            );
        } catch (CalDavException $e) {
            Flux::toast(text: $e->getMessage(), heading: __('Synchronisation fehlgeschlagen: :name', ['name' => $group->name]), variant: 'danger', duration: 10000);
        }
    }

    public function syncAll(): void
    {
        $this->authorize('admin');

        $sync = app(CalendarSync::class);
        $ok = 0;
        $failed = [];

        foreach (Group::whereNotNull('caldav_url')->ordered()->get() as $group) {
            try {
                $sync->sync($group);
                $ok++;
            } catch (CalDavException) {
                $failed[] = $group->name;
            }
        }

        if ($failed === []) {
            Flux::toast(text: trans_choice(':count Kalender synchronisiert.|:count Kalender synchronisiert.', $ok), variant: 'success');
        } else {
            Flux::toast(
                text: __('Fehler bei: :groups', ['groups' => implode(', ', $failed)]),
                heading: trans_choice(':count Kalender synchronisiert.|:count Kalender synchronisiert.', $ok),
                variant: 'warning',
                duration: 10000,
            );
        }
    }
}
