<?php

namespace App\Http\Controllers;

use App\Support\CalendarOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Kalender zum Einbetten per <iframe>. Die Seite kommt ohne Livewire-Anfragen
 * aus (Sitzungs-Cookies stehen in fremden iframes nicht zur Verfügung) und lädt
 * die Termine aus dem öffentlichen JSON-Feed.
 *
 * Parameter:
 *  groups, locations, tags  kommagetrennte Slugs (feste Vorauswahl)
 *  view                      Ansicht (siehe CalendarOptions::VIEWS), Standard:
 *                            alle Termine ab heute als Liste
 *  filter=1                  Gruppen-/Tag-Filter im Kalender anzeigen
 *  header=0                  Navigationsleiste ausblenden
 *  theme=light|dark|auto     Farbschema
 *  lang=de|en                Sprache (siehe SetLocale)
 */
class EmbedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $view = (string) $request->query('view', CalendarOptions::EMBED_VIEW);

        $config = [
            'groups' => CalendarOptions::slugList($request->query('groups')),
            'locations' => CalendarOptions::slugList($request->query('locations')),
            'tags' => CalendarOptions::slugList($request->query('tags')),
            'view' => in_array($view, CalendarOptions::VIEWS, true) ? $view : CalendarOptions::EMBED_VIEW,
            'filter' => $request->boolean('filter'),
            'header' => $request->query('header', '1') !== '0',
            'theme' => in_array($request->query('theme'), ['light', 'dark'], true) ? $request->query('theme') : 'auto',
        ];

        $groups = CalendarOptions::groups()
            ->when($config['groups'], fn ($c) => $c->whereIn('slug', $config['groups']))
            ->values();

        // Einbettung auf fremden Websites erlaubt die Route (EmbedPolicy)
        return response()->view('embed', [
            'config' => $config,
            'groups' => $groups,
            'tags' => $config['filter'] ? CalendarOptions::tags() : collect(),
        ]);
    }
}
