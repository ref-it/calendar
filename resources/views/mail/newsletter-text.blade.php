@php
    $lines = [$issue->title('de'), $issue->title('en'), ''];

    foreach ($issue->days() as $day => $events) {
        $date = \Illuminate\Support\Carbon::parse($day);
        $lines[] = '===== '.$date->copy()->locale('de')->isoFormat(__('formats.weekday_long', locale: 'de')).' | '.$date->copy()->locale('en')->isoFormat(__('formats.weekday_long', locale: 'en')).' =====';
        $lines[] = '';

        foreach ($events as $event) {
            $lines[] = '*'.$event->title.'*';
            $lines[] = implode(' | ', array_filter([\App\Support\NewsletterIssue::time($event), $event->location->name ?? $event->location_raw, $event->group->name]));
            if ($event->description) {
                $lines[] = implode('', array_column(\App\Support\LinkedText::parts($event->description, 500), 'text'));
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

{!! __('newsletter.mail.more', locale: 'de') !!} {!! __('newsletter.mail.calendar', locale: 'de') !!} <{!! config('app.url') !!}>.

{!! __('newsletter.mail.more', locale: 'en') !!} {!! __('newsletter.mail.calendar', locale: 'en') !!} <{!! config('app.url') !!}>.

......................................

{!! config('calendar.newsletter.organization') ?: config('app.name') !!}
{!! config('calendar.newsletter.website') ?: config('app.url') !!}
@if ($unsubscribeUrl)

{!! __('newsletter.unsubscribe', locale: 'de') !!} / {!! __('newsletter.unsubscribe', locale: 'en') !!}: {!! $unsubscribeUrl !!}
@endif
