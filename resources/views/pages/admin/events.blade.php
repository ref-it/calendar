<?php

use App\Livewire\Concerns\SortsTable;
use App\Models\Event;
use App\Models\HappyHour;
use App\Models\Menu;
use App\Models\Group;
use App\Models\Location;
use App\Models\Monitor;
use App\Models\Tag;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Carbon;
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

    public ?int $happyHourEventId = null;

    public ?int $happyHourId = null;

    public ?int $deletingHappyHourId = null;

    public bool $lastRound = false;

    public bool $closing = false;

    /** @var list<string> */
    public array $menuIds = [];

    public string $drink = '';

    public string $price = '';

    public string $info = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'group', 'location', 'tag', 'period'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function happyHourEvent(): ?Event
    {
        return $this->happyHourEventId
            ? Event::manageableBy($this->user())->with(['happyHours' => fn ($q) => $q->orderBy('starts_at')])->find($this->happyHourEventId)
            : null;
    }

    public function manageHappyHours(int $eventId): void
    {
        $event = Event::manageableBy($this->user())->findOrFail($eventId);
        $this->happyHourEventId = $event->id;
        $this->lastRound = $event->last_round;
        $this->closing = $event->closing;
        $this->menuIds = $event->menus()->pluck('menus.id')->map(fn ($id) => (string) $id)->all();
        unset($this->happyHourEvent);
        $this->newHappyHour();
        Flux::modal('happy-hours')->show();
    }

    public function updatedLastRound(bool $value): void
    {
        $this->lastRound = $this->announce('last_round', $value, ['last_round']);
    }

    public function updatedMenuIds(): void
    {
        $event = $this->happyHourEvent ?? abort(404);

        $manageable = Menu::manageableBy($this->user())->pluck('id');
        $event->menus()->sync($event->menus()->pluck('menus.id')->diff($manageable)
            ->merge($manageable->intersect(array_map('intval', $this->menuIds)))->unique()->values()->all());
        Monitor::notifyAll(Monitor::showing('menus'));
        unset($this->happyHourEvent);
    }

    public function updatedClosing(bool $value): void
    {
        $this->closing = $this->announce('closing', $value, ['closing', 'closed']);
    }

    /**
     * @param  list<string>  $slides
     */
    private function announce(string $attribute, bool $value, array $slides): bool
    {
        $event = $this->happyHourEvent ?? abort(404);

        if (! $event->hasEndTime()) {
            return false;
        }

        $event->forceFill([$attribute => $value])->save();
        Monitor::notifyAll(Monitor::query()->where(function ($query) use ($slides) {
            foreach ($slides as $slide) {
                $query->orWhereJsonContains('slides', $slide);
            }
        }));
        unset($this->happyHourEvent);

        return $value;
    }

    public function newHappyHour(): void
    {
        $event = $this->happyHourEvent ?? abort(404);
        $start = $event->all_day ? $event->starts_at->copy()->setTime(18, 0) : $event->starts_at;

        $this->resetHappyHourForm();
        $this->starts_at = $start->format('Y-m-d\TH:i');
        $this->ends_at = $start->copy()->addHour()->format('Y-m-d\TH:i');
    }

    public function editHappyHour(int $id): void
    {
        $happyHour = $this->happyHourEvent?->happyHours->find($id) ?? abort(404);

        $this->resetHappyHourForm();
        $this->happyHourId = $happyHour->id;
        $this->drink = $happyHour->drink;
        $this->price = $happyHour->price;
        $this->info = (string) $happyHour->info;
        $this->starts_at = $happyHour->starts_at->format('Y-m-d\TH:i');
        $this->ends_at = $happyHour->ends_at->format('Y-m-d\TH:i');
    }

    public function saveHappyHour(): void
    {
        $event = $this->happyHourEvent ?? abort(404);

        $this->validate([
            'drink' => ['required', 'string', 'max:40'],
            'price' => ['required', 'string', 'max:20'],
            'info' => ['nullable', 'string', 'max:80'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ], [], [
            'drink' => 'Getränk',
            'price' => 'Preis',
            'info' => 'Hinweis',
            'starts_at' => 'Beginn',
            'ends_at' => 'Ende',
        ]);

        $attributes = [
            'drink' => trim($this->drink),
            'price' => trim($this->price),
            'info' => trim($this->info) ?: null,
            'starts_at' => Carbon::parse($this->starts_at),
            'ends_at' => Carbon::parse($this->ends_at),
        ];

        if ($this->happyHourId) {
            ($event->happyHours->find($this->happyHourId) ?? abort(404))->update($attributes);
        } else {
            $event->happyHours()->create($attributes);
        }

        Flux::toast(text: __('Happy Hour gespeichert.'), variant: 'success');
        unset($this->happyHourEvent);
        $this->newHappyHour();
    }

    public function deleteHappyHour(int $id): void
    {
        if ($this->deletingHappyHourId !== $id) {
            $this->deletingHappyHourId = $id;

            return;
        }

        ($this->happyHourEvent?->happyHours->find($id) ?? abort(404))->delete();

        Flux::toast(text: __('Happy Hour gelöscht.'));
        unset($this->happyHourEvent);
        $this->newHappyHour();
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }

    private function resetHappyHourForm(): void
    {
        $this->reset('happyHourId', 'deletingHappyHourId', 'drink', 'price', 'info', 'starts_at', 'ends_at');
        $this->resetValidation();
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
            <flux:table.column>{{ __('Bar') }}</flux:table.column>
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
                    <flux:table.cell>
                        <flux:button size="sm" :variant="$event->happy_hours_count || $event->menus_count || $event->last_round || $event->closing ? 'filled' : 'ghost'" icon="beer" wire:click="manageHappyHours({{ $event->id }})"
                            :aria-label="__('Bar-Einstellungen für :title', ['title' => $event->title])">
                            {{ $event->happy_hours_count ?: '' }}
                            @if ($event->menus_count)
                                <flux:icon.martini variant="micro" :title="trans_choice(':count Getränkekarte|:count Getränkekarten', $event->menus_count)" />
                            @endif
                            @if ($event->last_round)
                                <flux:icon.bell variant="micro" :title="__('Letzte Runde')" />
                            @endif
                            @if ($event->closing)
                                <flux:icon.door-closed variant="micro" :title="__('Schließung')" />
                            @endif
                        </flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-8 text-center">
                        <flux:text>{{ __('Keine Termine gefunden.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="happy-hours" class="w-full md:w-[40rem]">
        @if ($event = $this->happyHourEvent)
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Bar') }}</flux:heading>
                    <flux:text class="mt-1">{{ $event->title }}, {{ $event->starts_at->isoFormat($event->all_day ? 'dd, DD.MM.YYYY' : 'dd, DD.MM.YYYY, HH:mm [Uhr]') }}</flux:text>
                </div>

                <flux:switch wire:model.live="lastRound" :label="__('Letzte Runde ankündigen')" :disabled="! $event->hasEndTime()"
                    :description="$event->hasEndTime()
                        ? __('Monitore zeigen von :from bis :to Uhr einen Countdown bis zum Bestellschluss.', ['from' => $event->ends_at?->copy()->subMinutes(Event::LAST_ROUND)->format('H:i'), 'to' => $event->ends_at?->copy()->subMinutes(Event::LAST_ORDERS)->format('H:i')])
                        : __('Nur für Termine mit Endzeit möglich.')" />

                <flux:switch wire:model.live="closing" :label="__('Schließung ankündigen')" :disabled="! $event->hasEndTime()"
                    :description="$event->hasEndTime()
                        ? __('Monitore zeigen ab :from Uhr „Wir schließen in Kürze“ und bis :to Uhr „Wir haben geschlossen“.', ['from' => $event->ends_at?->copy()->subMinutes(Event::LAST_ORDERS)->format('H:i'), 'to' => $event->ends_at?->copy()->addMinutes(Event::CLOSED_FOR)->format('H:i')])
                        : __('Nur für Termine mit Endzeit möglich.')" />

                <flux:separator :text="__('Getränkekarten')" />

                @php($menus = Menu::query()->manageableBy(auth()->user())->orderBy('name')->get(['id', 'name']))
                @if ($menus->isNotEmpty())
                    <flux:checkbox.group wire:model.live="menuIds" :description="$event->hasEndTime() ? __('Monitore zeigen die ausgewählten Karten, solange der Termin läuft.') : __('Nur für Termine mit Endzeit möglich.')">
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($menus as $menu)
                                <flux:checkbox :value="(string) $menu->id" :label="$menu->name" :disabled="! $event->hasEndTime()" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @else
                    <flux:text>
                        {{ __('Noch keine Getränkekarten angelegt.') }}
                        <flux:link :href="route('admin.menus')" wire:navigate>{{ __('Karten verwalten') }}</flux:link>
                    </flux:text>
                @endif

                <flux:separator :text="__('Happy Hours')" />

                @if ($event->happyHours->isNotEmpty())
                    <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-600">
                        @foreach ($event->happyHours as $happyHour)
                            <div wire:key="happy-hour-{{ $happyHour->id }}" @class(['flex items-center gap-3 px-3 py-2', 'bg-zinc-50 dark:bg-zinc-700/50' => $happyHourId === $happyHour->id])>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-medium text-zinc-800 dark:text-white">{{ $happyHour->drink }} · {{ $happyHour->price }}</div>
                                    <div class="truncate text-sm text-zinc-500">
                                        {{ $happyHour->starts_at->isoFormat('dd, DD.MM., HH:mm') }}–{{ $happyHour->ends_at->isoFormat($happyHour->ends_at->isSameDay($happyHour->starts_at) ? 'HH:mm' : 'dd, DD.MM., HH:mm') }} {{ __('Uhr') }}{{ $happyHour->info ? ' · '.$happyHour->info : '' }}
                                    </div>
                                </div>
                                <flux:button size="sm" variant="ghost" icon="pencil" wire:click="editHappyHour({{ $happyHour->id }})" :aria-label="__('Bearbeiten')" />
                                @if ($deletingHappyHourId === $happyHour->id)
                                    <flux:button size="sm" variant="danger" icon="trash" wire:click="deleteHappyHour({{ $happyHour->id }})">{{ __('Wirklich löschen') }}</flux:button>
                                @else
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteHappyHour({{ $happyHour->id }})" :aria-label="__('Löschen')" />
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <flux:text>{{ __('Für diesen Termin gibt es noch keine Happy Hour.') }}</flux:text>
                @endif

                <form wire:submit="saveHappyHour" class="space-y-4">
                    <flux:separator :text="$happyHourId ? __('Happy Hour bearbeiten') : __('Neue Happy Hour')" />

                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <flux:input wire:model="drink" :label="__('Getränk')" :placeholder="__('z. B. Cocktails')" maxlength="40" required />
                        <flux:input wire:model="price" :label="__('Preis')" :placeholder="__('z. B. 3 €')" maxlength="20" required />
                        <flux:input wire:model="starts_at" type="datetime-local" :label="__('Beginn')" required />
                        <flux:input wire:model="ends_at" type="datetime-local" :label="__('Ende')" required />
                    </div>
                    <flux:input wire:model="info" :label="__('Hinweis')" :placeholder="__('z. B. nur an der Bar im Keller')" maxlength="80" />

                    <div class="flex gap-2">
                        <flux:spacer />
                        @if ($happyHourId)
                            <flux:button variant="ghost" wire:click="newHappyHour">{{ __('Abbrechen') }}</flux:button>
                        @endif
                        <flux:button type="submit" variant="primary" :icon="$happyHourId ? 'save' : 'plus'">{{ $happyHourId ? __('Speichern') : __('Hinzufügen') }}</flux:button>
                    </div>
                </form>
            </div>
        @endif
    </flux:modal>
</div>
