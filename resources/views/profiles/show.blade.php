{{-- Seite einer Gruppe oder eines Orts; $profile, $events (anstehend), $calendarUrl --}}
@php
    $isLocation = $profile instanceof \App\Models\Location;
    $hasMap = $isLocation && $profile->latitude !== null && $profile->longitude !== null;
@endphp

<x-layouts.public :title="$profile->name">
    <div class="mx-auto max-w-7xl space-y-10">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="$isLocation ? route('locations.index') : route('groups.index')" wire:navigate>
                {{ $isLocation ? __('Orte') : __('Gruppen') }}
            </flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $profile->name }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        {{-- Bei Orten mit Koordinaten steht die Karte rechts neben der Beschreibung --}}
        <div @class(['grid gap-8', 'lg:grid-cols-[minmax(0,1fr)_28rem]' => $hasMap])>
            <header class="flex flex-col gap-6 sm:flex-row sm:items-start">
                @include('profiles.logo', ['profile' => $profile, 'size' => 'size-24'])

                <div class="min-w-0 flex-1 space-y-4">
                    <div class="space-y-1">
                        <flux:heading size="xl" level="1">{{ $profile->name }}</flux:heading>
                        @if ($isLocation && $profile->address)
                            <flux:text>{{ $profile->address }}</flux:text>
                        @endif
                    </div>

                    @if ($profile->description)
                        <div class="max-w-3xl whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $profile->description }}</div>
                    @endif

                    @if ($profile->url || $profile->socialLinks())
                        <div class="flex flex-wrap gap-2">
                            @if ($profile->url)
                                <flux:button size="sm" icon="globe" :href="$profile->url" target="_blank" rel="noopener">{{ __('Website') }}</flux:button>
                            @endif
                            @foreach ($profile->socialLinks() as $link)
                                <flux:button size="sm" :icon="$link->platform->icon()" :href="$link->url" target="_blank" rel="noopener me">{{ $link->label() }}</flux:button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </header>

            @if ($hasMap)
                <section class="space-y-3">
                    <div x-data="locationMap({{ $profile->latitude }}, {{ $profile->longitude }})"
                         class="relative h-72 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                        <div x-ref="map" class="size-full"></div>
                        <x-map-consent />
                    </div>
                    <flux:button size="sm" icon="map" :href="$profile->mapUrl()" target="_blank" rel="noopener">{{ __('In OpenStreetMap öffnen') }}</flux:button>
                </section>
            @endif
        </div>

        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2">{{ __('Nächste Termine') }}</flux:heading>
                <flux:button size="sm" icon="calendar-days" :href="$calendarUrl">{{ __('Alle Termine im Kalender') }}</flux:button>
            </div>

            @include('profiles.events', ['events' => $events, 'hide' => $isLocation ? 'location' : 'group'])
        </section>
    </div>
</x-layouts.public>
