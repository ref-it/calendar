<?php

use App\Livewire\Concerns\ReordersRecords;
use App\Models\Monitor;
use App\Models\MonitorIcon;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Termin-Icons')] class extends Component {
    use ReordersRecords;

    public ?int $editingId = null;

    public string $keywords = '';
    public string $icon = '';
    public string $test = '';

    /**
     * @return Collection<int, MonitorIcon>
     */
    #[Computed]
    public function iconRules(): Collection
    {
        return MonitorIcon::query()->ordered()->get();
    }

    #[Computed]
    public function preview(): ?string
    {
        return trim($this->test) === '' ? null : MonitorIcon::match($this->iconRules, [$this->test]);
    }

    /**
     * @return Builder<MonitorIcon>
     */
    protected function reorderQuery(): Builder
    {
        return MonitorIcon::query()->ordered();
    }

    protected function reordered(): void
    {
        Monitor::notifyAll();
    }

    public function create(): void
    {
        $this->reset('editingId', 'keywords', 'icon');
        $this->resetValidation();
        Flux::modal('icon-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetValidation();
        $rule = MonitorIcon::findOrFail($id);

        $this->editingId = $rule->id;
        $this->keywords = $rule->keywords;
        $this->icon = $rule->icon;

        Flux::modal('icon-form')->show();
    }

    public function save(): void
    {
        $this->icon = (string) preg_replace('/^(fa-solid\s+)?fa-/', '', trim($this->icon));

        $this->validate([
            'keywords' => ['required', 'string', 'max:255'],
            'icon' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/'],
        ], [], ['keywords' => 'Stichwörter', 'icon' => 'Icon']);

        $rule = $this->editingId ? MonitorIcon::findOrFail($this->editingId) : new MonitorIcon;
        if (! $rule->exists) {
            $rule->sort_order = (int) MonitorIcon::max('sort_order') + 1;
        }

        $rule->fill([
            'keywords' => implode(', ', array_filter(array_map('trim', explode(',', $this->keywords)))),
            'icon' => $this->icon,
        ])->save();

        Flux::modal('icon-form')->close();
        Flux::toast(text: __('Icon-Regel gespeichert.'), variant: 'success');
        $this->reset('editingId', 'keywords', 'icon');
    }

    public function delete(int $id): void
    {
        MonitorIcon::findOrFail($id)->delete();

        Flux::modal('delete-icon-'.$id)->close();
        Flux::toast(text: __('Icon-Regel gelöscht.'));
    }
}; ?>

<div class="space-y-6">
    @assets
        @vite('resources/css/fontawesome.css')
    @endassets

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Termin-Icons') }}</flux:heading>
            <flux:subheading>{{ __('Enthält der Titel oder ein Tag eines Termins eines der Stichwörter, zeigen die Monitore das Icon. Die oberste passende Regel gilt, die Reihenfolge lässt sich per Ziehen ändern; sonst wird das Gruppenlogo oder ein Kalender angezeigt.') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neue Regel') }}</flux:button>
    </div>

    <div class="flex max-w-xl items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="test" :label="__('Ausprobieren')" :placeholder="__('Termintitel oder Tag, z. B. Weinabend')" icon="magnifying-glass" class="flex-1" />
        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
            @if ($test !== '')
                <i class="fa-solid fa-{{ $this->preview ?? 'calendar' }} {{ $this->preview ? 'text-accent' : 'text-zinc-400' }}" aria-hidden="true"></i>
            @endif
        </div>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column class="w-8"><span class="sr-only">{{ __('Reihenfolge') }}</span></flux:table.column>
            <flux:table.column class="w-16">{{ __('Icon') }}</flux:table.column>
            <flux:table.column>{{ __('Stichwörter') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows wire:sort="reorder">
            @forelse ($this->iconRules as $rule)
                <flux:table.row :key="$rule->id" wire:sort:item="{{ $rule->id }}">
                    <flux:table.cell>
                        <span wire:sort:handle class="flex cursor-grab items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing dark:hover:text-zinc-200" title="{{ __('Ziehen zum Verschieben') }}">
                            <flux:icon name="grip-vertical" class="size-5" />
                        </span>
                    </flux:table.cell>
                    <flux:table.cell>
                        <span class="flex size-10 items-center justify-center rounded-lg bg-zinc-100 text-lg dark:bg-zinc-700" title="{{ $rule->icon }}">
                            <i class="fa-solid fa-{{ $rule->icon }}" aria-hidden="true"></i>
                        </span>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($rule->keywordList() as $keyword)
                                <flux:badge size="sm" class="rounded-md!">{{ $keyword }}</flux:badge>
                            @endforeach
                        </div>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen')" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $rule->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                @unless ($loop->first)
                                    <flux:menu.item icon="arrow-up" wire:click="move({{ $rule->id }}, -1)">{{ __('Nach oben') }}</flux:menu.item>
                                @endunless
                                @unless ($loop->last)
                                    <flux:menu.item icon="arrow-down" wire:click="move({{ $rule->id }}, 1)">{{ __('Nach unten') }}</flux:menu.item>
                                @endunless
                                <flux:modal.trigger :name="'delete-icon-'.$rule->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'delete-icon-'.$rule->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Regel löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('Termine mit diesen Stichwörtern bekommen dann ein anderes Icon.') }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $rule->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Regeln angelegt.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="icon-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Regel bearbeiten') : __('Neue Regel') }}</flux:heading>

            <flux:input wire:model="keywords" :label="__('Stichwörter')" :placeholder="__('Wein, Wine')" :description:trailing="__('Durch Kommas getrennt. Groß- und Kleinschreibung spielt keine Rolle; ein Stichwort passt auch am Wortanfang, „Grill“ also auch auf „Grillabend“.')" required />

            <div class="flex items-end gap-4">
                <flux:input wire:model.live.debounce.300ms="icon" :label="__('Icon')" placeholder="wine-glass" class="flex-1" required />
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
                    @if (preg_match('/^[a-z0-9-]+$/', $icon))
                        <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>
                    @endif
                </div>
            </div>
            <flux:text size="sm" class="-mt-4">
                {{ __('Name eines kostenlosen „Solid“-Icons von Font Awesome.') }}
                <flux:link href="https://fontawesome.com/search?ic=free&s=solid" target="_blank" rel="noopener">{{ __('Icons durchsuchen') }}</flux:link>
            </flux:text>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
