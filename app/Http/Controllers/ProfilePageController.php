<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Support\CalendarOptions;
use Illuminate\Contracts\View\View;

/**
 * Öffentliche Seiten der Gruppen und Orte: Übersicht sowie Logo,
 * Beschreibung, Website, Social-Media-Links und die nächsten Termine.
 */
class ProfilePageController extends Controller
{
    /** Anzahl der Termine auf einer Seite */
    public const UPCOMING_LIMIT = 10;

    public function groups(): View
    {
        return view('profiles.index', [
            'title' => __('common.groups'),
            'items' => Group::query()->public()->ordered()
                ->withCount(['events as upcoming_count' => fn ($q) => $q->upcoming()->notCancelled()])
                ->get(),
        ]);
    }

    public function group(Group $group): View
    {
        abort_unless($group->is_public, 404);

        return view('profiles.show', [
            'profile' => $group,
            'events' => Event::query()->upcomingPublic()->whereBelongsTo($group)->limit(self::UPCOMING_LIMIT)->get(),
            'calendarUrl' => CalendarOptions::url(route('home'), ['groups' => [$group->slug]]),
            'icalUrl' => route('groups.ical', $group),
        ]);
    }

    public function locations(): View
    {
        return view('profiles.index', [
            'title' => __('common.locations'),
            'items' => Location::query()->orderBy('name')
                ->withCount(['events as upcoming_count' => fn ($q) => $q->upcoming()->notCancelled()
                    ->whereHas('group', fn ($q) => $q->where('is_public', true))])
                ->get(),
        ]);
    }

    public function location(Location $location): View
    {
        return view('profiles.show', [
            'profile' => $location,
            'events' => Event::query()->upcomingPublic()->whereBelongsTo($location)->limit(self::UPCOMING_LIMIT)->get(),
            'calendarUrl' => CalendarOptions::url(route('home'), ['locations' => [$location->slug]]),
            'icalUrl' => route('locations.ical', $location),
        ]);
    }
}
