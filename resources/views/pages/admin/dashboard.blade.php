<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\SyncsGroups;
use App\Models\Event;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('admin.dashboard.title')] class extends Component {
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
            <flux:heading size="xl" level="1">{{ __('admin.dashboard.title') }}</flux:heading>
            <flux:subheading>{{ __('admin.dashboard.intro') }}</flux:subheading>
        </div>

        @can('admin')
            <flux:button wire:click="syncAll" icon="refresh-cw" wire:loading.attr="disabled" wire:target="syncAll">
                {{ __('admin.sync.all') }}
            </flux:button>
        @endcan
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (array_filter([
            ['label' => __('common.groups'), 'value' => $this->stats['groups'], 'icon' => 'user-group', 'href' => route('admin.groups'), 'admin' => true],
            ['label' => __('common.locations'), 'value' => $this->stats['locations'], 'icon' => 'map-pin', 'href' => route('admin.locations'), 'admin' => true],
            ['label' => __('admin.dashboard.upcoming'), 'value' => $this->stats['upcoming'], 'icon' => 'calendar-days', 'href' => route('admin.events'), 'admin' => false],
            ['label' => __('admin.dashboard.unknown_locations'), 'hint' => __('admin.locations.unmatched'), 'value' => $this->stats['unmatched'], 'icon' => 'question-mark-circle', 'href' => route('admin.locations'), 'admin' => true],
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
            <flux:heading size="lg">{{ __('admin.dashboard.sync') }}</flux:heading>

            @forelse ($this->groups as $group)
                <div class="flex items-center justify-between gap-4" wire:key="group-{{ $group->id }}">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $group->name }}</div>
                            <flux:text size="sm">
                                @if (! $group->hasCalendar())
                                    {{ __('admin.dashboard.no_calendar') }}
                                @elseif ($group->last_sync_error)
                                    <span class="text-red-600 dark:text-red-400">{{ Str::limit($group->last_sync_error, 80) }}</span>
                                @elseif ($group->last_synced_at)
                                    {{ __('admin.dashboard.sync_status', ['count' => $group->upcoming_count, 'time' => $group->last_synced_at->diffForHumans()]) }}
                                @else
                                    {{ __('admin.dashboard.never_synced') }}
                                @endif
                            </flux:text>
                        </div>
                    </div>

                    @if ($group->hasCalendar())
                        <flux:button size="sm" variant="ghost" icon="refresh-cw" wire:click="syncGroup({{ $group->id }})" wire:loading.attr="disabled" :tooltip="__('admin.dashboard.sync_now')" />
                    @endif
                </div>
            @empty
                @can('admin')
                    <flux:text>
                        {{ __('admin.groups.empty') }}
                        <flux:link :href="route('admin.groups')" wire:navigate>{{ __('admin.dashboard.create_group') }}</flux:link>
                    </flux:text>
                @else
                    <flux:text>{{ __('admin.dashboard.no_linked_group') }}</flux:text>
                @endcan
            @endforelse
        </flux:card>

        <flux:card class="space-y-4">
            <flux:heading size="lg">{{ __('common.next_events') }}</flux:heading>

            @forelse ($this->nextEvents as $event)
                <div class="flex items-start gap-3" wire:key="event-{{ $event->id }}">
                    <span class="mt-1.5 size-2.5 shrink-0 rounded-full" style="background-color: {{ $event->group->color }}"></span>
                    <div class="min-w-0">
                        <div class="truncate font-medium">{{ $event->title }}</div>
                        <flux:text size="sm">
                            {{ $event->starts_at->isoFormat(__('formats.weekday_short_date')).($event->all_day ? '' : $event->starts_at->format(', H:i')) }}
                            · {{ $event->group->name }}
                            @if ($event->location || $event->location_raw)
                                · {{ $event->location?->name ?? $event->location_raw }}
                            @endif
                        </flux:text>
                    </div>
                </div>
            @empty
                <flux:text>{{ __('admin.dashboard.no_events') }}</flux:text>
            @endforelse
        </flux:card>
    </div>
</div>
