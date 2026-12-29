<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\ReordersRecords;
use App\Livewire\Concerns\SortsTable;
use App\Livewire\Concerns\SyncsGroups;
use App\Models\Group;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('common.groups')] class extends Component {
    use ReordersRecords;
    use SortsTable;
    use SyncsGroups;

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return $this->applySort(
            Group::query()->withCount(['events', 'events as upcoming_count' => fn ($q) => $q->upcoming()]),
            fn ($q) => $q->ordered(),
        )->orderBy('name')->get();
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'events' => 'upcoming_count', 'synced' => 'last_synced_at'];
    }

    /**
     * @return Builder<Group>
     */
    protected function reorderQuery(): Builder
    {
        return Group::query()->ordered();
    }

    public function delete(int $id): void
    {
        $group = Group::findOrFail($id);
        $group->delete();

        Flux::modal('delete-group-'.$id)->close();
        Flux::toast(text: __('admin.groups.deleted', ['name' => $group->name]));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('common.groups') }}</flux:heading>
            <flux:subheading>{{ __('admin.groups.intro') }}</flux:subheading>
        </div>

        <div class="flex gap-2">
            <flux:button wire:click="syncAll" icon="refresh-cw" wire:loading.attr="disabled" wire:target="syncAll">{{ __('admin.sync.all') }}</flux:button>
            <flux:button :href="route('admin.groups.create')" wire:navigate variant="primary" icon="plus">{{ __('admin.groups.create') }}</flux:button>
        </div>
    </div>

    @if ($this->groups->isEmpty())
        <flux:callout icon="info" :heading="__('admin.groups.empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">{{ __('common.order') }}</span></flux:table.column>
                <x-sort-column column="name" :sort-by="$sortBy" :direction="$sortDirection">{{ __('common.group') }}</x-sort-column>
                <flux:table.column>{{ __('common.calendar') }}</flux:table.column>
                <x-sort-column column="events" :sort-by="$sortBy" :direction="$sortDirection">{{ __('common.events') }}</x-sort-column>
                <x-sort-column column="synced" :sort-by="$sortBy" :direction="$sortDirection">{{ __('admin.groups.last_sync') }}</x-sort-column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows :wire:sort="$sortBy === '' ? 'reorder' : null" wire:key="groups-{{ $sortBy ?: 'manual' }}">
                @foreach ($this->groups as $group)
                    <flux:table.row :key="$group->id" wire:sort:item="{{ $group->id }}">
                        <flux:table.cell>
                            @if ($sortBy === '')
                                <span wire:sort:handle class="flex cursor-grab items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing dark:hover:text-zinc-200" title="{{ __('common.drag') }}">
                                    <flux:icon name="grip-vertical" class="size-5" />
                                </span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                                <div>
                                    <a href="{{ route('admin.groups.edit', ['group' => $group->id]) }}" wire:navigate class="font-medium text-zinc-800 hover:underline dark:text-white">{{ $group->name }}</a>
                                    <div class="text-xs text-zinc-500">{{ $group->slug }}</div>
                                </div>
                                @unless ($group->is_public)
                                    <flux:badge size="sm" color="zinc" icon="eye-off">{{ __('admin.groups.private') }}</flux:badge>
                                @endunless
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($group->hasCalendar())
                                <span class="block max-w-64 truncate" title="{{ implode("\n", $group->calendarUrls()) }}">{{ collect($group->calendarUrls())->map(fn ($url) => parse_url($url, PHP_URL_HOST))->unique()->implode(', ') }}</span>
                            @else
                                <flux:text>—</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <span title="{{ __('admin.groups.event_counts') }}">{{ $group->upcoming_count }} / {{ $group->events_count }}</span>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($group->last_sync_error)
                                <flux:tooltip :content="$group->last_sync_error">
                                    <flux:badge size="sm" color="red" icon="triangle-exclamation-point">{{ __('admin.groups.error') }}</flux:badge>
                                </flux:tooltip>
                            @elseif ($group->last_synced_at)
                                <span title="{{ $group->last_synced_at->isoFormat('LLL') }}">{{ $group->last_synced_at->diffForHumans() }}</span>
                            @else
                                <flux:text>—</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown>
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $group->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" :href="route('admin.groups.edit', ['group' => $group->id])" wire:navigate>{{ __('common.edit') }}</flux:menu.item>
                                    @if ($sortBy === '')
                                        @unless ($loop->first)
                                            <flux:menu.item icon="arrow-up" wire:click="move({{ $group->id }}, -1)">{{ __('common.move_up') }}</flux:menu.item>
                                        @endunless
                                        @unless ($loop->last)
                                            <flux:menu.item icon="arrow-down" wire:click="move({{ $group->id }}, 1)">{{ __('common.move_down') }}</flux:menu.item>
                                        @endunless
                                    @endif
                                    @if ($group->hasCalendar())
                                        <flux:menu.item icon="refresh-cw" wire:click="syncGroup({{ $group->id }})">{{ __('admin.groups.sync') }}</flux:menu.item>
                                    @endif
                                    <flux:modal.trigger :name="'delete-group-'.$group->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'delete-group-'.$group->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.groups.delete_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.groups.delete_text', ['name' => $group->name, 'count' => $group->events_count]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $group->id }})">{{ __('common.delete') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
