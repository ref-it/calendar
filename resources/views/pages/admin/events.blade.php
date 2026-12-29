<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\SortsTable;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[TranslatedTitle('common.events')] class extends Component {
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
        if (in_array($property, ['search', 'group', 'location', 'tag', 'period'], true)) {
            $this->resetPage();
        }
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }

    /**
     * @return LengthAwarePaginator<int, Event>
     */
    #[Computed]
    public function events(): LengthAwarePaginator
    {
        $query = Event::query()
            ->manageableBy($this->user())
            ->with(['group', 'location', 'tags'])
            ->withCount(['happyHours', 'menus'])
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
        return Group::manageableBy($this->user())->ordered()->get(['id', 'name']);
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
        <flux:heading size="xl" level="1">{{ __('common.events') }}</flux:heading>
        <flux:subheading>{{ __('admin.events.intro') }}</flux:subheading>
    </div>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <flux:input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('admin.events.search')" clearable />

        <flux:select wire:model.live="period">
            <flux:select.option value="upcoming">{{ __('admin.events.upcoming') }}</flux:select.option>
            <flux:select.option value="past">{{ __('admin.events.past') }}</flux:select.option>
            <flux:select.option value="all">{{ __('admin.events.all') }}</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="group">
            <flux:select.option value="">{{ __('admin.events.all_groups') }}</flux:select.option>
            @foreach ($this->groups as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="location">
            <flux:select.option value="">{{ __('common.all_locations') }}</flux:select.option>
            <flux:select.option value="none">{{ __('admin.events.without_location') }}</flux:select.option>
            @foreach ($this->locations as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="tag">
            <flux:select.option value="">{{ __('common.all_tags') }}</flux:select.option>
            @foreach ($this->tags as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->events->total() === 0)
        <flux:callout icon="info" :heading="__('admin.events.empty')" />
    @else
        <flux:table :paginate="$this->events">
            <flux:table.columns>
                <x-sort-column column="date" :sort-by="$sortBy" :direction="$sortDirection">{{ __('admin.events.date') }}</x-sort-column>
                <x-sort-column column="title" :sort-by="$sortBy" :direction="$sortDirection">{{ __('admin.events.event_title') }}</x-sort-column>
                <x-sort-column column="group" :sort-by="$sortBy" :direction="$sortDirection">{{ __('common.group') }}</x-sort-column>
                <x-sort-column column="location" :sort-by="$sortBy" :direction="$sortDirection">{{ __('common.location') }}</x-sort-column>
                <flux:table.column>{{ __('common.tags') }}</flux:table.column>
                <flux:table.column>{{ __('common.bar') }}</flux:table.column>
                <flux:table.column />
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->events as $event)
                    <flux:table.row :key="$event->id">
                        <flux:table.cell class="tabular-nums">
                            {{ $event->starts_at->isoFormat(__('formats.weekday_numeric')) }}
                            <div class="text-xs text-zinc-500">
                                {{ $event->all_day ? __('common.all_day') : $event->starts_at->format('H:i').($event->ends_at ? '–'.$event->ends_at->format('H:i') : '') }}
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.events.edit', $event) }}" wire:navigate @class(['max-w-80 truncate font-medium text-zinc-800 hover:underline dark:text-white', 'line-through' => $event->isCancelled()]) title="{{ $event->title }}">{{ $event->title }}</a>
                                @if ($event->isCancelled())
                                    <flux:badge color="red" size="sm">{{ __('common.cancelled') }}</flux:badge>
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
                                <div class="flex max-w-64 items-center gap-1 text-zinc-500" title="{{ __('admin.events.unmatched') }}">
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
                                    <flux:badge size="sm" @class(['opacity-50 line-through' => ! $tag->is_visible]) :title="$tag->is_visible ? null : __('admin.events.hidden_tag')">{{ $tag->name }}</flux:badge>
                                @endforeach
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-3 text-zinc-500 dark:text-zinc-400">
                                @foreach ([
                                    ['beer', $event->happy_hours_count, trans_choice('admin.events.happy_hour_count', $event->happy_hours_count)],
                                    ['martini', $event->menus_count, trans_choice('admin.events.menu_count', $event->menus_count)],
                                    ['bell', (int) $event->last_round, __('admin.events.last_round')],
                                    ['door-closed', (int) $event->closing, __('admin.events.closing')],
                                ] as [$icon, $count, $label])
                                    @if ($count)
                                        <span class="flex items-center gap-1 tabular-nums" role="img" aria-label="{{ $label }}" title="{{ $label }}">
                                            <flux:icon :icon="$icon" variant="micro" />
                                            @if ($count > 1)
                                                {{ $count }}
                                            @endif
                                        </span>
                                    @endif
                                @endforeach
                            </div>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button size="sm" variant="ghost" icon="pencil" :href="route('admin.events.edit', $event)" wire:navigate :aria-label="__('admin.events.edit', ['title' => $event->title])" />
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
