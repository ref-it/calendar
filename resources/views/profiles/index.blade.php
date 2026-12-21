{{-- Übersicht der Gruppen oder Orte; $items: Collection<Group|Location> mit upcoming_count --}}
@php
    $upcoming = fn (int $count) => trans_choice('{0} Keine anstehenden Termine|{1} 1 anstehender Termin|[2,*] :count anstehende Termine', $count);
    $mapPoints = $items
        ->filter(fn ($item) => $item instanceof \App\Models\Location && $item->latitude !== null && $item->longitude !== null)
        ->map(fn ($item) => [
            'name' => $item->name,
            'address' => $item->address,
            'page' => $item->pageUrl(),
            'lat' => (float) $item->latitude,
            'lng' => (float) $item->longitude,
            'upcoming' => $upcoming($item->upcoming_count),
        ])
        ->values();
@endphp

<x-layouts.public :title="$title">
    <div class="mx-auto max-w-7xl space-y-6">
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>

        @if ($mapPoints->isNotEmpty())
            <div x-data="locationsMap({{ Js::encode($mapPoints) }})"
                 class="relative h-96 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div x-ref="map" class="size-full"></div>
                <x-map-consent />
            </div>
        @endif

        @if ($items->isEmpty())
            <flux:text>{{ __('Noch keine Einträge.') }}</flux:text>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($items as $item)
                    <a href="{{ $item->pageUrl() }}" wire:navigate
                       class="flex gap-4 rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-800 dark:hover:border-zinc-600">
                        @include('profiles.logo', ['profile' => $item, 'size' => 'size-14'])
                        <div class="min-w-0 space-y-1">
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $item->name }}</div>
                            @if ($item instanceof \App\Models\Location && $item->address)
                                <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ $item->address }}</div>
                            @endif
                            <div class="text-sm text-zinc-500 dark:text-zinc-400">
                                {{ $upcoming($item->upcoming_count) }}
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.public>
