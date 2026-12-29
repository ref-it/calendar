{{-- Seite einer Gruppe oder eines Orts; $profile, $events (anstehend), $calendarUrl, $icalUrl --}}
@php
    $isLocation = $profile instanceof \App\Models\Location;
    $next = $isLocation ? null : $events->first(fn ($event) => ! $event->isCancelled());
    $hasMap = $isLocation && $profile->latitude !== null && $profile->longitude !== null;
@endphp

<x-layouts.public :title="$profile->name">
    <div class="mx-auto max-w-7xl space-y-8">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="$isLocation ? route('locations.index') : route('groups.index')" wire:navigate>
                {{ $isLocation ? __('common.locations') : __('common.groups') }}
            </flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $profile->name }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        {{-- Rechts bei Orten die Karte, bei Gruppen der nächste Termin --}}
        <div @class([
            'grid gap-6',
            'lg:grid-cols-[minmax(0,1fr)_28rem]' => $hasMap,
            'event-tint rounded-xl p-5 sm:p-6' => ! $isLocation,
            'lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-center' => $next,
        ]) @if (! $isLocation) style="--event-color: {{ $profile->color }}" @endif>
            <header class="flex flex-col gap-5 sm:flex-row sm:items-start">
                @include('profiles.logo', ['profile' => $profile, 'size' => 'size-20'])

                <div class="min-w-0 flex-1 space-y-4">
                    <div class="space-y-1">
                        <h1 class="text-2xl font-semibold text-zinc-900 sm:text-3xl dark:text-white">{{ $profile->name }}</h1>
                        @if ($isLocation && $profile->address)
                            <flux:text>{{ $profile->address }}</flux:text>
                        @endif
                    </div>

                    @if ($profile->description)
                        <div class="whitespace-pre-line text-zinc-700 dark:text-zinc-200">{{ $profile->description }}</div>
                    @endif

                    <div class="flex flex-wrap gap-2">
                        @include('partials.subscribe', ['url' => $icalUrl])
                        @if ($profile->url)
                            <flux:button size="sm" icon="globe" :href="$profile->url" target="_blank" rel="noopener">{{ __('common.website') }}</flux:button>
                        @endif
                        @foreach ($profile->socialLinks() as $link)
                            <flux:button size="sm" :icon="$link->platform->icon()" :href="$link->url" target="_blank" rel="noopener me">{{ $link->label() }}</flux:button>
                        @endforeach
                    </div>
                </div>
            </header>

            @if ($next)
                <a href="{{ $next->pageUrl() }}" wire:navigate class="group block rounded-lg bg-white p-4 transition-shadow hover:shadow-sm focus-visible:outline-2 focus-visible:outline-accent dark:bg-zinc-900/50 dark:hover:bg-zinc-900/70">
                    <span class="event-ink block text-sm font-medium">{{ __('profiles.next_event') }}</span>
                    <span class="mt-0.5 mb-1 block text-lg [overflow-wrap:anywhere]"><span class="text-link font-semibold">{{ $next->title }}</span></span>
                    <span class="block text-sm text-zinc-600 dark:text-zinc-300">{{ $next->timeLabel(withDate: true) }}</span>
                    @if ($place = $next->location->name ?? $next->location_raw)
                        <span class="block text-sm text-zinc-600 dark:text-zinc-300">{{ $place }}</span>
                    @endif
                </a>
            @endif

            @if ($hasMap)
                <section class="space-y-3">
                    <div x-data="locationMap({{ $profile->latitude }}, {{ $profile->longitude }})"
                         class="relative h-72 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                        <div x-ref="map" class="size-full"></div>
                        <x-map-consent />
                    </div>
                    <flux:button size="sm" icon="map" :href="$profile->mapUrl()" target="_blank" rel="noopener">{{ __('calendar.event.open_map') }}</flux:button>
                </section>
            @endif
        </div>

        <section class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">{{ __('common.next_events') }}</h2>
                <flux:button size="sm" icon="calendar-days" :href="$calendarUrl">{{ __('profiles.all_events') }}</flux:button>
            </div>

            @forelse ($events->groupBy(fn ($event) => $event->starts_at->isoFormat('MMMM YYYY')) as $month => $monthEvents)
                <div class="space-y-2">
                    <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-300">{{ $month }}</h3>
                    @include('profiles.events', ['events' => $monthEvents, 'hide' => $isLocation ? 'location' : 'group'])
                </div>
            @empty
                <flux:text>{{ __('profiles.no_events') }}</flux:text>
            @endforelse
        </section>
    </div>
</x-layouts.public>
