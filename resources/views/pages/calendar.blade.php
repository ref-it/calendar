<?php

use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\CalendarOptions;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Öffentliche Kalenderansicht. Die Filter liegen als Livewire-Eigenschaften in
 * der URL (teilbare Links); FullCalendar lädt die Termine direkt aus dem Feed.
 */
new #[Layout('components.layouts.public'), Title('Kalender')] class extends Component {
    /** Ab so vielen Gruppen bzw. Orten erhält die Filterliste ein Suchfeld. */
    public const FILTER_SEARCH_FROM = 8;

    /** @var list<string> */
    #[Url(except: [])]
    public array $groups = [];

    /** @var list<string> */
    #[Url(except: [])]
    public array $locations = [];

    /** @var list<string> */
    #[Url(except: [])]
    public array $tags = [];

    #[Url(except: '')]
    public string $q = '';

    /** @return Collection<int, Group> */
    #[Computed(persist: true, seconds: 300)]
    public function groupOptions(): Collection
    {
        return CalendarOptions::groups();
    }

    /** @return Collection<int, Location> */
    #[Computed(persist: true, seconds: 300)]
    public function locationOptions(): Collection
    {
        return CalendarOptions::locations();
    }

    /** @return Collection<int, Tag> */
    #[Computed(persist: true, seconds: 300)]
    public function tagOptions(): Collection
    {
        return CalendarOptions::tags();
    }

    public function activeFilterCount(): int
    {
        return count($this->groups) + count($this->locations) + count($this->tags) + ($this->q !== '' ? 1 : 0);
    }

    public function resetFilters(): void
    {
        $this->reset(['groups', 'locations', 'tags', 'q']);
    }
}; ?>

<div x-data="calendarView({{ Js::encode([
        'feedUrl' => route('events.feed'),
        'view' => 'dayGridMonth',
        'homeUrl' => route('home'),
        'livewire' => true,
    ]) }})"
    class="mx-auto grid max-w-7xl gap-8 [--calendar-sticky-top:4rem] lg:grid-cols-[16rem_1fr]">

    {{-- Filter --}}
    <aside class="space-y-6" x-data="filterPanel">
        <div class="flex items-center justify-between lg:hidden">
            <flux:button x-on:click="toggle()" icon="funnel" size="sm">
                {{ __('Filter') }}
                @if ($this->activeFilterCount())
                    <flux:badge size="sm" color="blue" class="ms-1">{{ $this->activeFilterCount() }}</flux:badge>
                @endif
            </flux:button>
        </div>

        <div x-show="open" x-collapse class="space-y-6">
            <label for="calendar-search" class="sr-only">{{ __('Termine durchsuchen') }}</label>
            <flux:input id="calendar-search" wire:model.live.debounce.400ms="q" icon="search" :placeholder="__('Termine durchsuchen …')" clearable />

            {{-- Lange Listen scrollen; ab FILTER_SEARCH_FROM Einträgen gibt es ein Suchfeld,
                 ausgewählte Einträge bleiben dabei sichtbar. --}}
            @if ($this->groupOptions->count() > 1)
                <flux:checkbox.group wire:model.live="groups" :label="__('Gruppen')" x-data="filterList('groups', {{ Js::encode($this->groupOptions->map->only('name', 'slug')->values()) }})">
                    @if ($this->groupOptions->count() >= $this::FILTER_SEARCH_FROM)
                        <label for="filter-groups" class="sr-only">{{ __('Gruppen filtern') }}</label>
                        <flux:input id="filter-groups" x-model="term" size="sm" icon="search" :placeholder="__('Gruppen filtern …')" class="mb-3" />
                    @endif
                    <div class="max-h-[10.5rem] space-y-3 overflow-y-auto pe-1">
                        @foreach ($this->groupOptions as $group)
                            <div x-show="visible(@js($group->name), @js($group->slug))" wire:key="g-{{ $group->id }}">
                                <flux:field variant="inline">
                                    <flux:checkbox :value="$group->slug" />
                                    <flux:label class="flex items-center gap-2">
                                        <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                                        {{ $group->name }}
                                    </flux:label>
                                </flux:field>
                            </div>
                        @endforeach
                        <flux:text x-show="empty" x-cloak size="sm">{{ __('Keine Treffer') }}</flux:text>
                    </div>
                </flux:checkbox.group>
            @endif

            @if ($this->locationOptions->isNotEmpty())
                <flux:checkbox.group wire:model.live="locations" :label="__('Orte')" x-data="filterList('locations', {{ Js::encode($this->locationOptions->map->only('name', 'slug')->values()) }})">
                    @if ($this->locationOptions->count() >= $this::FILTER_SEARCH_FROM)
                        <label for="filter-locations" class="sr-only">{{ __('Orte filtern') }}</label>
                        <flux:input id="filter-locations" x-model="term" size="sm" icon="search" :placeholder="__('Orte filtern …')" class="mb-3" />
                    @endif
                    <div class="max-h-[10.5rem] space-y-3 overflow-y-auto pe-1">
                        @foreach ($this->locationOptions as $location)
                            <div x-show="visible(@js($location->name), @js($location->slug))" wire:key="l-{{ $location->id }}">
                                <flux:checkbox :value="$location->slug" :label="$location->name" />
                            </div>
                        @endforeach
                        <flux:text x-show="empty" x-cloak size="sm">{{ __('Keine Treffer') }}</flux:text>
                    </div>
                </flux:checkbox.group>
            @endif

            @if ($this->tagOptions->isNotEmpty())
                <flux:checkbox.group wire:model.live="tags" :label="__('Tags')" variant="pills">
                    @foreach ($this->tagOptions as $tag)
                        <flux:checkbox :value="$tag->slug" :label="$tag->name" wire:key="t-{{ $tag->id }}" />
                    @endforeach
                </flux:checkbox.group>
            @endif

            @if ($this->activeFilterCount())
                <flux:button wire:click="resetFilters" variant="ghost" size="sm" icon="x">{{ __('Filter zurücksetzen') }}</flux:button>
            @endif
        </div>
    </aside>

    {{-- Kalender / Karte --}}
    <section class="w-full min-w-0 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:radio.group x-model="mode" variant="segmented">
                <flux:radio value="calendar" icon="calendar-days">{{ __('Kalender') }}</flux:radio>
                <flux:radio value="map" icon="map">{{ __('Karte') }}</flux:radio>
            </flux:radio.group>

            <div class="flex items-center gap-2 text-sm text-zinc-500">
                <flux:icon.loading x-show="loading" class="size-4" />
                <span x-show="failed" x-cloak class="text-red-600">{{ __('Termine konnten nicht geladen werden.') }}</span>
            </div>
        </div>

        <div wire:ignore x-show="mode === 'calendar'">
            <div x-ref="calendar"></div>
        </div>

        <div wire:ignore x-show="mode === 'map'" x-cloak class="space-y-2">
            <div class="relative h-[70vh] overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div x-ref="overview" class="size-full"></div>
                <x-map-consent />
            </div>
            <flux:text size="sm">
                {{ __('Die Karte zeigt die Orte der Termine im gewählten Zeitraum.') }}
                <span x-show="events.length > 0 && mappedCount === 0">{{ __('Für diese Termine sind keine Orte mit Koordinaten hinterlegt.') }}</span>
            </flux:text>
        </div>
    </section>

    @include('partials.event-details')
</div>
