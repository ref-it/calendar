<?php

namespace App\Services\Monitors;

use App\Models\Canteen;
use App\Models\Event;
use App\Models\HappyHour;
use App\Models\Menu;
use App\Models\Monitor;
use App\Models\MonitorIcon;
use App\Models\Slide;
use App\Models\Tag;
use App\Models\Warning;
use App\Models\WeatherForecast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Inhalte eines Monitors für die Anzeige.
 */
class MonitorData
{
    /**
     * @return array<string, mixed>
     */
    public function for(Monitor $monitor): array
    {
        $weather = $monitor->dwd_station_id && ($monitor->shows('weather') || $monitor->shows('forecast'))
            ? WeatherForecast::find($monitor->dwd_station_id)?->data
            : null;

        return [
            'version' => self::version(),
            'name' => $monitor->name,
            'slides' => array_values(array_intersect(array_keys(Monitor::SLIDES), $monitor->slides)),
            'duration' => $monitor->slide_duration,
            'events' => $monitor->shows('events')
                ? $this->events($monitor)
                : [],
            'happyHours' => $monitor->shows('happy_hours')
                ? $this->happyHours($monitor)
                : [],
            'menus' => $monitor->shows('menus')
                ? $this->menus($monitor)
                : [],
            'closings' => $monitor->shows('closing') || $monitor->shows('closed')
                ? array_values($monitor->closings()->get()
                    ->map(fn (Event $event) => [
                        'id' => $event->id,
                        'color' => $event->group->color,
                        'closing' => [
                            'start' => $event->ends_at?->copy()->subMinutes(Event::LAST_ORDERS)->toIso8601String(),
                            'end' => $event->ends_at?->toIso8601String(),
                        ],
                        'closed' => [
                            'start' => $event->ends_at?->toIso8601String(),
                            'end' => $event->ends_at?->copy()->addMinutes(Event::CLOSED_FOR)->toIso8601String(),
                        ],
                    ])
                    ->all())
                : [],
            'closedMessages' => $monitor->shows('closed') ? $monitor->closedMessages() : [],
            'lastRounds' => $monitor->shows('last_round')
                ? array_values($monitor->lastRounds()->get()
                    ->map(fn (Event $event) => [
                        'id' => $event->id,
                        'start' => $event->ends_at?->copy()->subMinutes(Event::LAST_ROUND)->toIso8601String(),
                        'end' => $event->ends_at?->copy()->subMinutes(Event::LAST_ORDERS)->toIso8601String(),
                        'color' => $event->group->color,
                    ])
                    ->all())
                : [],
            'weather' => $weather,
            'canteens' => $monitor->shows('canteen')
                ? $monitor->canteens()->orderBy('name')->get()
                    ->filter(fn (Canteen $canteen) => (bool) $canteen->todaysMenu($monitor->locale))
                    ->map(fn (Canteen $canteen) => ['name' => $canteen->name, 'groups' => $canteen->todaysMenu($monitor->locale)])
                    ->values()->all()
                : [],
            'media' => $monitor->shows('media')
                ? $monitor->mediaSlides()->shownOn(today())->with('sources')->orderBy('name')->get()
                    ->map(fn (Slide $slide) => $slide->toDisplay())->all()
                : [],
            'warnings' => $monitor->nina_ars
                ? Warning::query()->where('ars', $monitor->nina_ars)->active()
                    ->orderByRaw("case when severity in ('Severe', 'Extreme') then 0 else 1 end")->orderByDesc('onset')->get()
                    ->map(fn (Warning $warning) => [
                        'title' => $warning->title,
                        'description' => $warning->description ? Str::limit($warning->description, 600) : null,
                        'severe' => in_array($warning->severity, ['Severe', 'Extreme'], true),
                        'expires' => $warning->expires?->toIso8601String(),
                    ])->all()
                : [],
        ];
    }

    /**
     * Stand der ausgelieferten Oberfläche: ändert er sich (neue Version
     * eingespielt), lädt die Anzeige sich neu.
     */
    public static function version(): string
    {
        $manifest = public_path('build/manifest.json');

        return is_file($manifest) ? (string) md5_file($manifest) : 'dev';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(Monitor $monitor): array
    {
        $icons = MonitorIcon::query()->ordered()->get();

        return array_values($monitor->events()->with('tags')->get()
            ->map(fn (Event $event) => $this->event($event, $icons))
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function happyHours(Monitor $monitor): array
    {
        $icons = MonitorIcon::query()->ordered()->get();

        return array_values($monitor->happyHours()->get()
            ->map(fn (HappyHour $happyHour) => [
                'id' => $happyHour->id,
                'start' => $happyHour->starts_at->toIso8601String(),
                'end' => $happyHour->ends_at->toIso8601String(),
                'drink' => $happyHour->drink,
                'price' => $happyHour->price,
                'info' => $happyHour->info,
                'icon' => MonitorIcon::match($icons, [$happyHour->drink]) ?? 'martini-glass-citrus',
                'color' => $happyHour->event->group->color,
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function menus(Monitor $monitor): array
    {
        return array_values($monitor->menuEvents()->get()
            ->flatMap(fn (Event $event) => $event->menus->sortBy('name')->map(fn (Menu $menu) => [
                'id' => $menu->id,
                'start' => $event->starts_at->toIso8601String(),
                'end' => $event->ends_at?->toIso8601String(),
                'color' => $event->group->color,
                'name' => $menu->name,
                'icon' => $menu->icon,
                'currency' => $menu->currency,
                'products' => $menu->visibleProducts(),
            ]))
            ->filter(fn (array $menu) => $menu['products'] !== [])
            ->all());
    }

    /**
     * @param  Collection<int, MonitorIcon>  $icons
     * @return array<string, mixed>
     */
    private function event(Event $event, Collection $icons): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'start' => $event->all_day ? $event->starts_at->toDateString() : $event->starts_at->toIso8601String(),
            'end' => $event->ends_at
                ? ($event->all_day ? $event->ends_at->toDateString() : $event->ends_at->toIso8601String())
                : null,
            'allDay' => $event->all_day,
            'cancelled' => $event->isCancelled(),
            'icon' => MonitorIcon::match($icons, [$event->title, ...$event->tags->map(fn (Tag $tag): string => $tag->name)->values()->all()]),
            'group' => ['name' => $event->group->name, 'color' => $event->group->color, 'logo' => $event->group->logoUrl()],
            'location' => $event->location->name ?? $event->location_raw,
            'description' => $event->description ? Str::limit($event->description, 400) : null,
            'link' => $event->link(),
        ];
    }
}
