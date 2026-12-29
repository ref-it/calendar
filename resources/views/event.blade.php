{{-- Seite eines Termins; $event, $more (weitere Termine der Gruppe) --}}
@php
    $location = $event->location;
    $hasMap = $location?->latitude !== null && $location?->longitude !== null;
    $hasPlace = $hasMap || $location?->address || $location?->description;
    $hasDetails = $event->description || $event->link();
@endphp

<x-layouts.public :title="$event->title">
    <div class="mx-auto max-w-7xl space-y-8">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="route('home')" wire:navigate>{{ __('common.calendar') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $event->title }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <header class="event-tint flex flex-col gap-5 rounded-xl p-5 sm:p-6 lg:flex-row lg:items-center lg:justify-between" style="--event-color: {{ $event->group->color }}">
            <div class="flex min-w-0 items-start gap-4 sm:items-center sm:gap-5">
                @include('partials.event-date', ['large' => true])
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1 lang="{{ \App\Support\Locale::DEFAULT }}" @class(['min-w-0 text-2xl font-semibold text-zinc-900 [overflow-wrap:anywhere] hyphens-auto sm:text-3xl dark:text-white', 'line-through decoration-2' => $event->isCancelled()])>{{ $event->title }}</h1>
                        @if ($event->isCancelled())
                            <flux:badge color="red">{{ __('common.cancelled') }}</flux:badge>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-x-5 gap-y-1.5 text-zinc-700 dark:text-zinc-200">
                        <div class="flex min-w-0 gap-2">
                            <flux:icon.clock variant="mini" class="mt-0.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                            <span>{{ $event->timeLabel() }}</span>
                        </div>
                        @if ($location || $event->location_raw)
                            <div class="flex min-w-0 gap-2">
                                <flux:icon.map-pin variant="mini" class="mt-0.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                                <div class="min-w-0 [overflow-wrap:anywhere]">
                                    <span class="sr-only">{{ __('common.location') }}:</span>
                                    @if ($location)
                                        <flux:link :href="$location->pageUrl()" wire:navigate>{{ $location->name }}</flux:link>
                                    @else
                                        {{ $event->location_raw }}
                                    @endif
                                </div>
                            </div>
                        @endif
                        <div class="flex min-w-0 gap-2">
                            <flux:icon.users variant="mini" class="mt-0.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                            <div class="min-w-0"><span class="sr-only">{{ __('common.group') }}:</span> <flux:link :href="$event->group->pageUrl()" wire:navigate>{{ $event->group->name }}</flux:link></div>
                        </div>
                        @if ($event->tags->isNotEmpty())
                            <div class="flex min-w-0 gap-2">
                                <flux:icon.tags variant="mini" class="mt-0.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                                <div class="flex min-w-0 flex-wrap gap-1.5">
                                    <span class="sr-only">{{ __('common.tags') }}:</span>
                                    @foreach ($event->tags as $tag)
                                        <a href="{{ \App\Support\CalendarOptions::url(route('home'), ['tags' => [$tag->slug]]) }}"
                                           class="rounded-md bg-zinc-800/8 px-2 py-0.5 text-sm font-medium text-zinc-800 transition-colors hover:bg-zinc-800/15 focus-visible:outline-2 focus-visible:outline-accent dark:bg-white/10 dark:text-white dark:hover:bg-white/20">{{ $tag->name }}</a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2" x-data="copyText">
                <flux:button class="grow sm:grow-0" variant="primary" icon="calendar-plus" :href="route('events.ical', $event)">{{ __('calendar.event.download') }}</flux:button>
                <flux:button class="grow sm:grow-0" icon="link" x-on:click="copy()">
                    <span x-show="!copied">{{ __('calendar.event.copy_link') }}</span>
                    <span x-show="copied" x-cloak>{{ __('calendar.event.link_copied') }}</span>
                </flux:button>
                <span x-ref="source" class="hidden">{{ $event->pageUrl() }}</span>
            </div>
        </header>

        @if ($hasDetails || $hasPlace)
            <div @class(['grid items-start gap-8', 'lg:grid-cols-[minmax(0,1fr)_24rem]' => $hasDetails && $hasPlace])>
                @if ($hasDetails)
                    <div class="min-w-0 space-y-5">
                        @if ($event->description)
                            <section>
                                <h2 class="sr-only">{{ __('common.description') }}</h2>
                                <div class="leading-7 whitespace-pre-line text-zinc-700 [overflow-wrap:anywhere] dark:text-zinc-200">{{ \App\Support\LinkedText::html($event->description) }}</div>
                            </section>
                        @endif

                        @if ($event->link())
                            <flux:button icon:trailing="external-link" :href="$event->link()" target="_blank" rel="noopener">{{ __('calendar.event.more_information') }}</flux:button>
                        @endif
                    </div>
                @endif

                @if ($hasPlace)
                    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                        @if ($hasMap)
                            <div x-data="locationMap({{ $location->latitude }}, {{ $location->longitude }})" class="relative h-60 border-b border-zinc-200 dark:border-zinc-700">
                                <div x-ref="map" class="size-full"></div>
                                <x-map-consent />
                            </div>
                        @endif
                        <div class="space-y-3 p-4">
                            <div>
                                <h2 class="font-semibold text-zinc-900 dark:text-white">{{ $location->name }}</h2>
                                @if ($location->address)
                                    <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $location->address }}</p>
                                @endif
                            </div>
                            @if ($location->description)
                                <p class="text-sm whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $location->description }}</p>
                            @endif
                            @if ($location->mapUrl())
                                <flux:button size="sm" icon="map" :href="$location->mapUrl()" target="_blank" rel="noopener">{{ __('calendar.event.open_map') }}</flux:button>
                            @endif
                        </div>
                    </section>
                @endif
            </div>
        @endif

        @if ($more->isNotEmpty())
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('calendar.event.more_of_group', ['group' => $event->group->name]) }}</h2>
                @include('profiles.events', ['events' => $more, 'hide' => 'group'])
            </section>
        @endif
    </div>
</x-layouts.public>
