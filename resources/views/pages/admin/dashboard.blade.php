<?php

use App\Livewire\Concerns\SyncsGroups;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Übersicht')] class extends Component {
    use SyncsGroups;

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return Group::query()
            ->manageableBy($this->user())
            ->withCount(['events as upcoming_count' => fn ($q) => $q->upcoming()])
            ->ordered()
            ->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'groups' => Group::count(),
            'locations' => Location::count(),
            'upcoming' => Event::manageableBy($this->user())->upcoming()->count(),
            'unmatched' => Event::upcoming()->whereNull('location_id')->whereNotNull('location_raw')->distinct()->count('location_raw'),
        ];
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }

    /**
     * @return Collection<int, Event>
     */
    #[Computed]
    public function nextEvents(): Collection
    {
        return Event::query()->manageableBy($this->user())->upcoming()->with(['group', 'location'])->orderBy('starts_at')->limit(8)->get();
    }
}; ?>

<div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Übersicht') }}</flux:heading>
            <flux:subheading>{{ __('Stand der Kalender und anstehende Termine') }}</flux:subheading>
        </div>

        @can('admin')
            <flux:button wire:click="syncAll" icon="refresh-cw" wire:loading.attr="disabled" wire:target="syncAll">
                {{ __('Alle synchronisieren') }}
            </flux:button>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (array_filter([
            ['label' => __('Gruppen'), 'value' => $this->stats['groups'], 'icon' => 'user-group', 'href' => route('admin.groups'), 'admin' => true],
            ['label' => __('Orte'), 'value' => $this->stats['locations'], 'icon' => 'map-pin', 'href' => route('admin.locations'), 'admin' => true],
            ['label' => __('Anstehende Termine'), 'value' => $this->stats['upcoming'], 'icon' => 'calendar-days', 'href' => route('admin.events'), 'admin' => false],
            ['label' => __('Unbekannte Orte'), 'hint' => __('Ortsangaben ohne Zuordnung'), 'value' => $this->stats['unmatched'], 'icon' => 'question-mark-circle', 'href' => route('admin.locations'), 'admin' => true],
        ], fn (array $card) => ! $card['admin'] || auth()->user()->isAdmin()) as $card)
            <a href="{{ $card['href'] }}" wire:navigate class="block h-full" @isset($card['hint']) title="{{ $card['hint'] }}" @endisset>
                <flux:card class="flex h-full items-center gap-4 transition hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                    <div class="rounded-lg bg-zinc-100 p-2 dark:bg-zinc-700">
                        <flux:icon :name="$card['icon']" class="size-6 text-zinc-500 dark:text-zinc-300" />
                    </div>
                    <div class="min-w-0">
                        <flux:text class="truncate">{{ $card['label'] }}</flux:text>
                        <flux:heading size="xl">{{ number_format($card['value'], 0, ',', '.') }}</flux:heading>
                    </div>
                </flux:card>
            </a>
        @endforeach
    </div>

    <div class="grid gap-8 xl:grid-cols-2">
        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Synchronisation') }}</flux:heading>

            @forelse ($this->groups as $group)
                <div class="flex items-center justify-between gap-4" wire:key="group-{{ $group->id }}">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $group->name }}</div>
                            <flux:text size="sm">
                                @if (! $group->hasCalendar())
                                    {{ __('Kein Kalender verknüpft') }}
                                @elseif ($group->last_sync_error)
                                    <span class="text-red-600 dark:text-red-400">{{ Str::limit($group->last_sync_error, 80) }}</span>
                                @elseif ($group->last_synced_at)
                                    {{ __(':count anstehende Termine · zuletzt :time', ['count' => $group->upcoming_count, 'time' => $group->last_synced_at->diffForHumans()]) }}
                                @else
                                    {{ __('Noch nicht synchronisiert') }}
                                @endif
                            </flux:text>
                        </div>
                    </div>

                    @if ($group->hasCalendar())
                        <flux:button size="sm" variant="ghost" icon="refresh-cw" wire:click="syncGroup({{ $group->id }})" wire:loading.attr="disabled" :tooltip="__('Jetzt synchronisieren')" />
                    @endif
                </div>
            @empty
                @can('admin')
                    <flux:text>
                        {{ __('Noch keine Gruppen angelegt.') }}
                        <flux:link :href="route('admin.groups')" wire:navigate>{{ __('Gruppe anlegen') }}</flux:link>
                    </flux:text>
                @else
                    <flux:text>{{ __('Mit keiner Ihrer Gruppen beim Identity Provider ist eine Gruppe verknüpft.') }}</flux:text>
                @endcan
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('Nächste Termine') }}</flux:heading>

            @forelse ($this->nextEvents as $event)
                <div class="flex items-start gap-3" wire:key="event-{{ $event->id }}">
                    <span class="mt-1.5 size-2.5 shrink-0 rounded-full" style="background-color: {{ $event->group->color }}"></span>
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $event->title }}</div>
                        <flux:text size="sm">
                            {{ $event->all_day ? $event->starts_at->isoFormat('dd, D. MMM') : $event->starts_at->isoFormat('dd, D. MMM, HH:mm') }}
                            · {{ $event->group->name }}
                            @if ($event->location || $event->location_raw)
                                · {{ $event->location?->name ?? $event->location_raw }}
                            @endif
                        </flux:text>
                    </div>
                </div>
            @empty
                <flux:text>{{ __('Keine anstehenden Termine.') }}</flux:text>
            @endforelse
        </flux:card>
    </div>
</div>
