<?php

use App\Livewire\Concerns\SortsTable;
use App\Models\Tag;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tags')] class extends Component {
    use SortsTable;

    /**
     * @return Collection<int, Tag>
     */
    #[Computed]
    public function tags(): Collection
    {
        return $this->applySort(
            Tag::query()->withCount(['events', 'events as upcoming_count' => fn ($q) => $q->upcoming()]),
            fn ($q) => $q->orderBy('name'),
        )->orderBy('name')->get();
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'slug' => 'slug', 'events' => 'upcoming_count', 'visible' => 'is_visible'];
    }

    public function toggle(int $id): void
    {
        $tag = Tag::findOrFail($id);
        $tag->update(['is_visible' => ! $tag->is_visible]);
    }

    public function deleteUnused(): void
    {
        $count = Tag::doesntHave('events')->delete();
        Flux::toast(text: trans_choice('{0} Keine ungenutzten Tags.|{1} 1 ungenutzter Tag gelöscht.|[2,*] :count ungenutzte Tags gelöscht.', $count));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Tags') }}</flux:heading>
            <flux:subheading>{{ __('Tags werden aus den Kategorien der Nextcloud-Termine übernommen. Hier legen Sie fest, welche im Kalender als Filter angeboten werden.') }}</flux:subheading>
        </div>

        <flux:button wire:click="deleteUnused" icon="trash">{{ __('Ungenutzte entfernen') }}</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <x-sort-column column="name" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Tag') }}</x-sort-column>
            <x-sort-column column="slug" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Kurzname') }}</x-sort-column>
            <x-sort-column column="events" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Termine') }}</x-sort-column>
            <x-sort-column column="visible" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Im Filter anzeigen') }}</x-sort-column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->tags as $tag)
                <flux:table.row :key="$tag->id">
                    <flux:table.cell><flux:badge size="sm">{{ $tag->name }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="text-zinc-500">{{ $tag->slug }}</flux:table.cell>
                    <flux:table.cell>{{ $tag->upcoming_count }} / {{ $tag->events_count }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:switch :checked="$tag->is_visible" wire:click="toggle({{ $tag->id }})" />
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Tags vorhanden. Tags entstehen automatisch aus den Kategorien der Termine in Nextcloud.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
