@extends('mail.layout', ['title' => $issue->heading('de'), 'titleEn' => $issue->heading('en'), 'preview' => $issue->preview()])

@php
    $cell = 'max-width: 800px; margin: 0 auto; text-align: left;';
    $icons = array_map(fn (string $icon) => $message->embed(resource_path("images/mail/{$icon}.png")), ['time' => 'clock', 'location' => 'map-pin', 'group' => 'users']);
    $isCut = fn ($event) => mb_strlen((string) $event->description) > \App\Support\NewsletterIssue::DESCRIPTION_LIMIT;
    $chevron = $issue->events->contains($isCut) ? $message->embed(resource_path('images/mail/chevron-right.png')) : null;
@endphp

@section('content')
    @foreach ($issue->days() as $day => $events)
        @php($date = \Illuminate\Support\Carbon::parse($day))
        <tr>
            <td class="bar line" style="padding: 12px 16px; background-color: #f4f4f5; border-bottom: 1px solid #e4e4e7;">
                <h2 style="{{ $cell }} font-size: 16px; line-height: 1.5;">
                    {{ $date->copy()->locale('de')->isoFormat(__('formats.weekday_long', locale: 'de')) }}
                    <span class="muted" lang="en" style="margin-left: 4px; font-size: 14px; font-weight: normal; color: #52525b;">{{ $date->copy()->locale('en')->isoFormat(__('formats.weekday_long', locale: 'en')) }}</span>
                </h2>
            </td>
        </tr>
        @foreach ($events as $event)
            @php($place = $event->location->name ?? $event->location_raw)
            <tr>
                <td class="line" style="padding: 16px; border-bottom: 1px solid #e4e4e7;">
                    <div class="text" style="{{ $cell }}">
                        <h3 style="margin: 0 0 4px; font-size: 16px; line-height: 1.4;">
                            @if ($event->link())
                                <a class="text" href="{{ $event->link() }}" style="color: #27272a; text-decoration: underline; text-decoration-color: #a1a1aa; text-underline-offset: 3px;">{{ $event->title }}</a>
                            @else
                                {{ $event->title }}
                            @endif
                        </h3>
                        <div class="muted" style="color: #52525b;">
                            @foreach (array_filter(['time' => \App\Support\NewsletterIssue::time($event), 'location' => $place, 'group' => $event->group->name]) as $key => $value)
                                <span style="display: inline-block; margin-right: 16px;"><img src="{{ $icons[$key] }}" alt="{{ __("common.{$key}", locale: 'de') }}:" width="16" height="16" style="width: 16px; height: 16px; margin-right: 4px; vertical-align: -3px; border: 0;"> {{ $value }}</span>
                            @endforeach
                        </div>
                        @if ($event->description)
                            <div style="margin-top: 8px;">{!! nl2br((string) \App\Support\LinkedText::html($event->description, 'class="text" style="color: #27272a;"', \App\Support\NewsletterIssue::DESCRIPTION_LIMIT)) !!}
                                @if ($isCut($event))
                                    <div style="margin-top: 12px;">
                                        <a class="button" href="{{ route('events.show', $event) }}" style="display: inline-block; padding: 6px 8px 6px 12px; border: 1px solid #e4e4e7; border-radius: 6px; font-weight: 500; text-decoration: none; color: #27272a;">{{ __('calendar.event.show_more', locale: 'de') }} / {{ __('calendar.event.show_more', locale: 'en') }} <img src="{{ $chevron }}" alt="" width="16" height="16" style="width: 16px; height: 16px; vertical-align: -3px; border: 0;"></a>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    @endforeach
    <tr>
        <td style="padding: 16px;">
            <div class="text" style="{{ $cell }}">
                @foreach (['de', 'en'] as $locale)
                    <p lang="{{ $locale }}" style="margin: 0;">{{ __('newsletter.mail.more', locale: $locale) }} <a href="{{ config('app.url') }}" style="color: #27272a;">{{ __('newsletter.mail.calendar', locale: $locale) }}</a>.</p>
                @endforeach
            </div>
        </td>
    </tr>
@endsection

@if ($unsubscribeUrl)
    @section('footer')
        <a href="{{ $unsubscribeUrl }}" style="display: inline-block; padding: 13px 16px; color: #ffffff;">{{ __('newsletter.unsubscribe', locale: 'de') }} / {{ __('newsletter.unsubscribe', locale: 'en') }}</a>
    @endsection
@endif
