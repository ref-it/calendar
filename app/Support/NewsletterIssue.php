<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Ausgabe des Newsletters: die Veranstaltungen der nächsten Woche (Montag bis Sonntag).
 */
class NewsletterIssue
{
    /** Längere Beschreibungen werden gekürzt und verweisen auf die Seite der Veranstaltung */
    public const DESCRIPTION_LIMIT = 250;

    /** Was in der Nacht zu Montag bis zu dieser Stunde endet, zählt zum Sonntag (wie im Kalender, calendar.js) */
    private const NIGHT_END = 4;

    /** @param Collection<int, Event> $events */
    private function __construct(
        public readonly Carbon $monday,
        public readonly Collection $events,
    ) {}

    public static function nextWeek(): self
    {
        $monday = now()->startOfWeek(Carbon::MONDAY)->addWeek();

        return new self($monday, Event::query()
            ->between($monday, $monday->copy()->addWeek())
            ->where(fn ($q) => $q
                ->where('starts_at', '>=', $monday)
                ->orWhere('ends_at', '>', $monday->copy()->setTime(self::NIGHT_END, 0)))
            ->notCancelled()
            ->whereHas('group', fn ($q) => $q->where('is_public', true))
            ->with(['group', 'location'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get());
    }

    public function key(): string
    {
        return $this->monday->toDateString();
    }

    /**
     * Termine nach Tagen; bereits laufende stehen am Montag.
     *
     * @return array<string, list<Event>>
     */
    public function days(): array
    {
        $days = [];

        foreach ($this->events as $event) {
            $days[max($event->starts_at->toDateString(), $this->key())][] = $event;
        }

        return $days;
    }

    public function title(string $locale): string
    {
        $sunday = $this->monday->copy()->addDays(6);
        $format = match (true) {
            $this->monday->isSameMonth($sunday) => __('formats.day', locale: $locale),
            $this->monday->isSameYear($sunday) => __('formats.day_month', locale: $locale),
            default => __('formats.day_month_year', locale: $locale),
        };

        return __('newsletter.mail.title', [
            'from' => $this->monday->copy()->settings(['locale' => $locale])->isoFormat($format),
            'to' => $sunday->settings(['locale' => $locale])->isoFormat(__('formats.day_month_year', locale: $locale)),
        ], $locale);
    }

    /** Titel, in dem Datumsangaben beim Umbruch zusammenbleiben */
    public function heading(string $locale): string
    {
        return (string) preg_replace('/(?<=\d|\d\.) (?=\p{Lu})|(?<=\p{L}) (?=\d{4})/u', "\u{A0}", $this->title($locale));
    }

    /** Vorschautext im Posteingang */
    public function preview(): string
    {
        $titles = $this->events->pluck('title')->unique();
        $shown = $titles->take(3)->implode(', ');
        $more = $titles->count() - 3;

        return $more > 0 ? __('newsletter.mail.preview', ['events' => $shown, 'count' => $more], 'de') : $shown;
    }

    public static function time(Event $event): string
    {
        if ($event->all_day) {
            $last = $event->ends_at?->copy()->subDay();

            return $last !== null && $last->gt($event->starts_at)
                ? $event->starts_at->format('d.m.').' – '.$last->format('d.m.')
                : __('common.all_day', locale: 'de').' / '.__('common.all_day', locale: 'en');
        }

        $end = $event->ends_at;

        if ($end === null || $end->equalTo($event->starts_at)) {
            return $event->starts_at->format('H:i');
        }

        return $end->lte($event->starts_at->copy()->addDay())
            ? $event->starts_at->format('H:i').' – '.$end->format('H:i')
            : $event->starts_at->format('d.m., H:i').' – '.$end->format('d.m., H:i');
    }
}
