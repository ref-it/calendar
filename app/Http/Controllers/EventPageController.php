<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Contracts\View\View;

/**
 * Öffentliche Seite eines Termins mit weiteren Terminen der Gruppe.
 */
class EventPageController extends Controller
{
    /** Anzahl der weiteren Termine */
    public const MORE_LIMIT = 5;

    public function __invoke(Event $event): View
    {
        abort_unless($event->group->is_public, 404);

        return view('event', [
            'event' => $event->load(['location', 'tags' => fn ($q) => $q->visible()->orderBy('name')]),
            'more' => Event::query()->upcomingPublic()->whereBelongsTo($event->group)->whereKeyNot($event->id)->limit(self::MORE_LIMIT)->get(),
        ]);
    }
}
