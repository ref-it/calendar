{{-- Seite eines Termins; $event, $more (weitere Termine der Gruppe) --}}
@php
    $location = $event->location;
    $hasMap = $location?->latitude !== null && $location?->longitude !== null;
@endphp

<x-layouts.public :title="$event->title">
    <div class="mx-auto max-w-7xl space-y-8">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('home')" wire:navigate>{{ __('common.calendar') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $event->title }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <header class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex min-w-0 items-center gap-5">
                @include('partials.event-date', ['large' => true])
                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1 lang="{{ \App\Support\Locale::DEFAULT }}" @class(['min-w-0 text-2xl font-semibold text-zinc-900 [overflow-wrap:anywhere] hyphens-auto sm:text-3xl dark:text-white', 'line-through decoration-2' => $event->isCancelled()])>{{ $event->title }}</h1>
                        @if ($event->isCancelled())
                            <flux:badge color="red">{{ __('common.cancelled') }}</flux:badge>
                        @endif
                    </div>
                    <p class="text-zinc-600 dark:text-zinc-300">{{ $event->timeLabel() }}</p>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2" x-data="copyText">
                <flux:button variant="primary" icon="calendar-plus" :href="route('events.ical', $event)">{{ __('calendar.event.download') }}</flux:button>
                <flux:button icon="link" x-on:click="copy()">
                    <span x-show="!copied">{{ __('calendar.event.copy_link') }}</span>
                    <span x-show="copied" x-cloak>{{ __('calendar.event.link_copied') }}</span>
                </flux:button>
                <span x-ref="source" class="hidden">{{ $event->pageUrl() }}</span>
            </div>
        </header>

        <div @class(['grid gap-8', 'lg:grid-cols-[minmax(0,1fr)_28rem]' => $hasMap])>
            <div class="min-w-0 space-y-6">
                <div class="space-y-2 text-zinc-800 dark:text-zinc-100">
                    @if ($location || $event->location_raw)
                        <div class="flex gap-3">
                            <flux:icon.map-pin variant="mini" class="mt-0.5 text-zinc-400 dark:text-zinc-500" />
                            <div class="min-w-0">
                                <span class="sr-only">{{ __('common.location') }}:</span>
                                @if ($location)
                                    <flux:link :href="$location->pageUrl()" wire:navigate>{{ $location->name }}</flux:link>
                                    @if ($location->address)
                                        <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $location->address }}</div>
                                    @endif
                                @else
                                    {{ $event->location_raw }}
                                @endif
                            </div>
                        </div>
                    @endif
                    <div class="flex gap-3">
                        <flux:icon.users variant="mini" class="mt-0.5 text-zinc-400 dark:text-zinc-500" />
                        <div><span class="sr-only">{{ __('common.group') }}:</span> <flux:link :href="$event->group->pageUrl()" wire:navigate>{{ $event->group->name }}</flux:link></div>
                    </div>
                </div>

                @if ($event->description)
                    <section class="space-y-2">
                        <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('common.description') }}</h2>
                        <div class="whitespace-pre-line text-zinc-700 [overflow-wrap:anywhere] dark:text-zinc-200">{{ \App\Support\LinkedText::html($event->description) }}</div>
                    </section>
                @endif

                @if ($event->tags->isNotEmpty())
                    <div class="flex flex-wrap gap-2">
                        @foreach ($event->tags as $tag)
                            <a href="{{ \App\Support\CalendarOptions::url(route('home'), ['tags' => [$tag->slug]]) }}"
                               class="rounded-md bg-zinc-800/6 px-2.5 py-1 text-sm font-medium text-zinc-800 transition-colors hover:bg-zinc-800/10 focus-visible:outline-2 focus-visible:outline-accent dark:bg-white/10 dark:text-white dark:hover:bg-white/15">{{ $tag->name }}</a>
                        @endforeach
                    </div>
                @endif

                @if ($event->link())
                    <flux:button size="sm" icon:trailing="external-link" :href="$event->link()" target="_blank" rel="noopener">{{ __('calendar.event.more_information') }}</flux:button>
                @endif
            </div>

            @if ($hasMap)
                <section class="space-y-3">
                    <div x-data="locationMap({{ $location->latitude }}, {{ $location->longitude }})"
                         class="relative h-72 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                        <div x-ref="map" class="size-full"></div>
                        <x-map-consent />
                    </div>
                    @if ($location->description)
                        <p class="text-sm whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $location->description }}</p>
                    @endif
                </section>
            @endif
        </div>

        @if ($more->isNotEmpty())
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('calendar.event.more_of_group', ['group' => $event->group->name]) }}</h2>
                @include('profiles.events', ['events' => $more, 'hide' => 'group'])
            </section>
        @endif
    </div>
</x-layouts.public>
