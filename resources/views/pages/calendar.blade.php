<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\SelectsFilters;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\CalendarOptions;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Öffentliche Kalenderansicht. Die Filter liegen als Livewire-Eigenschaften in
 * der URL (teilbare Links); FullCalendar lädt die Termine direkt aus dem Feed.
 */
new #[Layout('components.layouts.public'), TranslatedTitle('common.calendar')] class extends Component {
    use SelectsFilters;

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
        'view' => 'dayGridWeek',
        'homeUrl' => route('home'),
        'livewire' => true,
    ]) }})"
    class="mx-auto max-w-7xl space-y-6 max-md:space-y-4 [--calendar-sticky-top:3.5rem] md:[--calendar-sticky-top:4rem]">
    <h1 class="sr-only">{{ __('common.calendar') }}</h1>

    @include('partials.mobile-bar')

    {{-- Filter --}}
    <search id="calendar-filters" class="block space-y-3" :class="filtersOpen ? '' : 'max-md:hidden'">
        <div class="flex flex-col gap-3 md:flex-row">
            <div class="min-w-0 grow">
                <label for="calendar-search" class="sr-only">{{ __('calendar.filter.search') }}</label>
                <flux:input id="calendar-search" wire:model.live.debounce.400ms="q" icon="search" :placeholder="__('calendar.filter.search_placeholder')" clearable />
            </div>
            <div class="flex gap-2 *:min-w-0 max-md:*:flex-1">
                @if ($this->groupOptions->count() > 1)
                    @include('partials.filter-dropdown', ['key' => 'groups', 'label' => __('common.groups'), 'search' => __('calendar.filter.search_groups'), 'options' => $this->groupOptions])
                @endif
                @if ($this->locationOptions->isNotEmpty())
                    @include('partials.filter-dropdown', ['key' => 'locations', 'label' => __('common.locations'), 'search' => __('calendar.filter.search_locations'), 'options' => $this->locationOptions])
                @endif
                @if ($this->tagOptions->isNotEmpty())
                    @include('partials.filter-dropdown', ['key' => 'tags', 'label' => __('common.tags'), 'search' => __('calendar.filter.search_tags'), 'options' => $this->tagOptions])
                @endif
            </div>
        </div>

        @if ($this->activeFilterCount())
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($this->activeFilters() as [$key, $slug, $name, $color])
                    @include('partials.filter-pill')
                @endforeach
                <flux:button wire:click="resetFilters" variant="ghost" size="sm">{{ __('calendar.filter.reset') }}</flux:button>
            </div>
        @endif
    </search>

    <section class="space-y-4" wire:ignore>
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 max-md:hidden">
            <div class="flex min-w-0 items-center gap-3">
                <flux:button.group class="shrink-0">
                    <flux:button icon="chevron-left" x-on:click="move('prev')" :aria-label="__('calendar.previous')" />
                    <flux:button icon="chevron-right" x-on:click="move('next')" :aria-label="__('calendar.next')" />
                </flux:button.group>
                <flux:button x-on:click="move('today')" x-bind:disabled="isCurrent">{{ __('common.today') }}</flux:button>
                <h2 class="min-w-0 text-xl leading-snug font-semibold text-zinc-900 dark:text-white" aria-live="polite">
                    <span x-text="title"></span>
                    <span x-show="weekNumber" x-text="weekNumber" class="text-sm font-normal whitespace-nowrap text-zinc-500 dark:text-zinc-400"></span>
                </h2>
                <flux:icon.loading x-show="loading" x-cloak class="size-4 shrink-0 text-zinc-500" />
            </div>

            <flux:radio.group x-model="tab" variant="segmented" :aria-label="__('calendar.view')">
                <flux:radio value="dayGridMonth">{{ __('calendar.month') }}</flux:radio>
                <flux:radio value="dayGridWeek">{{ __('calendar.week') }}</flux:radio>
                <flux:radio value="listMonth">{{ __('calendar.list') }}</flux:radio>
                <flux:radio value="map">{{ __('common.map') }}</flux:radio>
            </flux:radio.group>
        </div>

        <div class="flex items-center justify-between gap-3 md:hidden">
            <h2 class="min-w-0 text-lg leading-snug font-semibold text-zinc-900 dark:text-white" x-text="agenda ? dayTitle : mobileTitle" aria-live="polite"></h2>
            <div class="flex shrink-0 items-center gap-2">
                <flux:button size="sm" x-show="agenda ? !isToday : !isCurrent" x-cloak x-on:click="move('today')">{{ __('common.today') }}</flux:button>
                <flux:button.group>
                    <flux:button size="sm" icon="chevron-left" x-on:click="step(-1)" :aria-label="__('calendar.previous')" />
                    <flux:button size="sm" icon="chevron-right" x-on:click="step(1)" :aria-label="__('calendar.next')" />
                </flux:button.group>
            </div>
        </div>

        <p x-show="failed" x-cloak class="text-sm text-red-600 dark:text-red-400">{{ __('calendar.failed') }}</p>

        <div x-show="!agenda" x-bind:data-mode="mode">
            <div x-ref="calendar"></div>
        </div>

        @include('partials.week-agenda')

        <div x-show="mode === 'map'" x-cloak class="space-y-2">
            <div class="relative h-[70vh] overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div x-ref="overview" class="size-full"></div>
                <x-map-consent />
            </div>
            <flux:text size="sm" x-show="events.length > 0 && mappedCount === 0">{{ __('calendar.map.no_coordinates') }}</flux:text>
        </div>
    </section>

    @include('partials.event-details')
</div>
