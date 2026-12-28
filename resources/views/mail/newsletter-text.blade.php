@php
    $lines = [$issue->title('de'), $issue->title('en'), ''];

    foreach ($issue->days() as $day => $events) {
        $date = \Illuminate\Support\Carbon::parse($day);
        $lines[] = '===== '.$date->copy()->locale('de')->isoFormat('dddd, D. MMMM').' | '.$date->copy()->locale('en')->isoFormat('dddd, D MMMM').' =====';
        $lines[] = '';

        foreach ($events as $event) {
            $lines[] = '*'.$event->title.'*';
            $lines[] = implode(' | ', array_filter([\App\Support\NewsletterIssue::time($event), $event->location->name ?? $event->location_raw, $event->group->name]));
            if ($event->description) {
                $lines[] = Str::limit($event->description, 500);
            }
            if ($event->link()) {
                $lines[] = $event->link();
            }
            $lines[] = '';
        }
    }
@endphp
{!! implode("\n", $lines) !!}
......................................

Alle Veranstaltungen findest du auch in unserem Veranstaltungskalender <{!! config('app.url') !!}>.

You can also find all events in our event calendar <{!! config('app.url') !!}>.

......................................

{!! config('calendar.newsletter.organization') ?: config('app.name') !!}
{!! config('calendar.newsletter.website') ?: config('app.url') !!}
@if ($unsubscribeUrl)

Abmelden / Unsubscribe: {!! $unsubscribeUrl !!}
@endif
