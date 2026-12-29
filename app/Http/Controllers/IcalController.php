<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Support\IcalFeed;
use Illuminate\Http\Response;

/**
 * Einzelne Termine und Abos (Gruppen, Orte) als iCalendar.
 */
class IcalController extends Controller
{
    /** Vergangene Tage im Abo */
    public const PAST_DAYS = 30;

    public function event(Event $event): Response
    {
        abort_unless($event->group->is_public, 404);

        return $this->respond(IcalFeed::from($event->title, [$event]), "veranstaltung-{$event->id}.ics", 'attachment');
    }

    public function group(Group $group): Response
    {
        abort_unless($group->is_public, 404);

        return $this->subscription($group);
    }

    public function location(Location $location): Response
    {
        return $this->subscription($location);
    }

    private function subscription(Group|Location $profile): Response
    {
        $events = Event::query()
            ->with(['group', 'location'])
            ->whereBelongsTo($profile)
            ->whereHas('group', fn ($q) => $q->where('is_public', true))
            ->where('starts_at', '>=', now()->subDays(self::PAST_DAYS)->startOfDay())
            ->orderBy('starts_at')
            ->get();

        return $this->respond(IcalFeed::from($profile->name, $events), $profile->slug.'.ics', 'inline');
    }

    private function respond(string $content, string $filename, string $disposition): Response
    {
        return response($content, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
