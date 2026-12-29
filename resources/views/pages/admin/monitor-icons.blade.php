<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\ReordersRecords;
use App\Models\Monitor;
use App\Models\MonitorIcon;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('admin.icons.title')] class extends Component {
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
        ], [], ['keywords' => __('admin.icons.keywords'), 'icon' => __('common.icon')]);

        $rule = $this->editingId ? MonitorIcon::findOrFail($this->editingId) : new MonitorIcon;
        if (! $rule->exists) {
            $rule->sort_order = (int) MonitorIcon::max('sort_order') + 1;
        }

        $rule->fill([
            'keywords' => implode(', ', array_filter(array_map('trim', explode(',', $this->keywords)))),
            'icon' => $this->icon,
        ])->save();

        Flux::modal('icon-form')->close();
        Flux::toast(text: __('admin.icons.saved'), variant: 'success');
        $this->reset('editingId', 'keywords', 'icon');
    }

    public function delete(int $id): void
    {
        MonitorIcon::findOrFail($id)->delete();

        Flux::modal('delete-icon-'.$id)->close();
        Flux::toast(text: __('admin.icons.deleted'));
    }
}; ?>

<div class="space-y-6">
    @assets
        @vite('resources/css/fontawesome.css')
    @endassets

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('admin.icons.title') }}</flux:heading>
            <flux:subheading>{{ __('admin.icons.intro') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('admin.icons.create') }}</flux:button>
    </div>

    <div class="flex items-end gap-4">
        <flux:input wire:model.live.debounce.300ms="test" :label="__('admin.icons.test')" :placeholder="__('admin.icons.test_example')" icon="magnifying-glass" class="flex-1" />
        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
            @if ($test !== '')
                <i class="fa-solid fa-{{ $this->preview ?? 'calendar' }} {{ $this->preview ? 'text-accent' : 'text-zinc-400' }}" aria-hidden="true"></i>
            @endif
        </div>
    </div>

    @if ($this->iconRules->isEmpty())
        <flux:callout icon="info" :heading="__('admin.icons.empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">{{ __('common.order') }}</span></flux:table.column>
                <flux:table.column class="w-16">{{ __('common.icon') }}</flux:table.column>
                <flux:table.column>{{ __('admin.icons.keywords') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows wire:sort="reorder">
                @foreach ($this->iconRules as $rule)
                    <flux:table.row :key="$rule->id" wire:sort:item="{{ $rule->id }}">
                        <flux:table.cell>
                            <span wire:sort:handle class="flex cursor-grab items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing dark:hover:text-zinc-200" title="{{ __('common.drag') }}">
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
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('admin.icons.actions')" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="edit({{ $rule->id }})">{{ __('common.edit') }}</flux:menu.item>
                                    @unless ($loop->first)
                                        <flux:menu.item icon="arrow-up" wire:click="move({{ $rule->id }}, -1)">{{ __('common.move_up') }}</flux:menu.item>
                                    @endunless
                                    @unless ($loop->last)
                                        <flux:menu.item icon="arrow-down" wire:click="move({{ $rule->id }}, 1)">{{ __('common.move_down') }}</flux:menu.item>
                                    @endunless
                                    <flux:modal.trigger :name="'delete-icon-'.$rule->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'delete-icon-'.$rule->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.icons.delete_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.icons.delete_text') }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $rule->id }})">{{ __('common.delete') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="icon-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('admin.icons.edit') : __('admin.icons.create') }}</flux:heading>

            <flux:input wire:model="keywords" :label="__('admin.icons.keywords')" :placeholder="__('admin.icons.keywords_example')" :description:trailing="__('admin.icons.keywords_hint')" required />

            <div class="flex items-end gap-4">
                <flux:input wire:model.live.debounce.300ms="icon" :label="__('common.icon')" placeholder="wine-glass" class="flex-1" required />
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
                    @if (preg_match('/^[a-z0-9-]+$/', $icon))
                        <i class="fa-solid fa-{{ $icon }}" aria-hidden="true"></i>
                    @endif
                </div>
            </div>
            <flux:text size="sm" class="-mt-4">{{ __('common.icon_hint') }}</flux:text>
            <flux:button class="-mt-3" size="sm" icon="external-link" href="https://fontawesome.com/search?ic=free&s=solid" target="_blank" rel="noopener">{{ __('common.browse_icons') }}</flux:button>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
