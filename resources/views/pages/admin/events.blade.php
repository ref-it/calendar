<?php

use App\Livewire\Concerns\SortsTable;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Termine')] class extends Component {
    use SortsTable;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $group = '';

    /** Ort-ID oder "none" für Termine ohne Zuordnung */
    #[Url]
    public string $location = '';

    #[Url]
    public string $tag = '';

    #[Url]
    public string $period = 'upcoming';

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Event>
     */
    #[Computed]
    public function events(): LengthAwarePaginator
    {
        $query = Event::query()
            ->with(['group', 'location', 'tags'])
            ->when($this->period === 'upcoming', fn ($q) => $q->upcoming())
            ->when($this->period === 'past', fn ($q) => $q->where('starts_at', '<', now()))
            ->when($this->group, fn ($q, $id) => $q->where('group_id', $id))
            ->when($this->location === 'none', fn ($q) => $q->whereNull('location_id'))
            ->when($this->location && $this->location !== 'none', fn ($q) => $q->where('location_id', $this->location))
            ->when($this->tag, fn ($q, $id) => $q->whereHas('tags', fn ($q) => $q->whereKey($id)))
            ->when($this->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->whereLike('title', "%{$s}%")
                ->orWhereLike('description', "%{$s}%")
                ->orWhereLike('location_raw', "%{$s}%")));

        // ohne Auswahl: vergangene Termine die neuesten zuerst, sonst chronologisch
        return $this->applySort($query, fn ($q) => $q->orderBy('starts_at', $this->period === 'past' ? 'desc' : 'asc'))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(50);
    }

    protected function sortable(): array
    {
        return [
            'date' => 'starts_at',
            'title' => 'title',
            'group' => fn ($q, string $dir) => $q->orderBy(Group::select('name')->whereColumn('groups.id', 'events.group_id'), $dir),
            'location' => fn ($q, string $dir) => $q
                ->orderBy(Location::select('name')->whereColumn('locations.id', 'events.location_id'), $dir)
                ->orderBy('location_raw', $dir),
        ];
    }

    /** @return Collection<int, Group> */
    #[Computed]
    public function groups(): Collection
    {
        return Group::ordered()->get(['id', 'name']);
    }

    /** @return Collection<int, Location> */
    #[Computed]
    public function locations(): Collection
    {
        return Location::orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, Tag> */
    #[Computed]
    public function tags(): Collection
    {
        return Tag::orderBy('name')->get(['id', 'name']);
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Termine') }}</flux:heading>
        <flux:subheading>{{ __('Aus den Nextcloud-Kalendern übernommene Termine. Änderungen bitte direkt in Nextcloud vornehmen.') }}</flux:subheading>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <flux:input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Suchen …')" clearable />

        <flux:select wire:model.live="period">
            <flux:select.option value="upcoming">{{ __('Anstehend') }}</flux:select.option>
            <flux:select.option value="past">{{ __('Vergangen') }}</flux:select.option>
            <flux:select.option value="all">{{ __('Alle') }}</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="group">
            <flux:select.option value="">{{ __('Alle Gruppen') }}</flux:select.option>
            @foreach ($this->groups as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="location">
            <flux:select.option value="">{{ __('Alle Orte') }}</flux:select.option>
            <flux:select.option value="none">{{ __('– ohne Zuordnung –') }}</flux:select.option>
            @foreach ($this->locations as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="tag">
            <flux:select.option value="">{{ __('Alle Tags') }}</flux:select.option>
            @foreach ($this->tags as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->events">
        <flux:table.columns>
            <x-sort-column column="date" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Datum') }}</x-sort-column>
            <x-sort-column column="title" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Titel') }}</x-sort-column>
            <x-sort-column column="group" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Gruppe') }}</x-sort-column>
            <x-sort-column column="location" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Ort') }}</x-sort-column>
            <flux:table.column>{{ __('Tags') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->events as $event)
                <flux:table.row :key="$event->id">
                    <flux:table.cell class="tabular-nums">
                        {{ $event->starts_at->isoFormat('dd, DD.MM.YYYY') }}
                        <div class="text-xs text-zinc-500">
                            {{ $event->all_day ? __('ganztägig') : $event->starts_at->format('H:i').($event->ends_at ? '–'.$event->ends_at->format('H:i') : '') }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-2">
                            <div @class(['max-w-80 truncate font-medium text-zinc-800 dark:text-white', 'line-through' => $event->isCancelled()]) title="{{ $event->title }}">{{ $event->title }}</div>
                            @if ($event->isCancelled())
                                <flux:badge color="red" size="sm">{{ __('Abgesagt') }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-2">
                            <span class="size-2.5 rounded-full" style="background-color: {{ $event->group->color }}"></span>
                            {{ $event->group->name }}
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($event->location)
                            <div class="flex items-center gap-1">
                                <flux:icon.map-pin variant="micro" class="text-green-600" />
                                {{ $event->location->name }}
                            </div>
                        @elseif ($event->location_raw)
                            <div class="flex max-w-64 items-center gap-1 text-zinc-500" title="{{ __('Keinem Ort zugeordnet') }}">
                                <flux:icon.circle-question-mark variant="micro" class="shrink-0 text-amber-500" />
                                <span class="truncate">{{ $event->location_raw }}</span>
                            </div>
                        @else
                            <flux:text>—</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($event->tags as $tag)
                                <flux:badge size="sm" @class(['opacity-50 line-through' => ! $tag->is_visible]) :title="$tag->is_visible ? null : __('im Filter ausgeblendet')">{{ $tag->name }}</flux:badge>
                            @endforeach
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="py-8 text-center">
                        <flux:text>{{ __('Keine Termine gefunden.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
