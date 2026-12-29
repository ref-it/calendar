<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Models\Canteen;
use App\Services\Monitors\CanteenMenu;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('admin.canteens.title')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';
    public string $external_id = '';
    public string $english_external_id = '';

    /**
     * @return Collection<int, Canteen>
     */
    #[Computed]
    public function canteens(): Collection
    {
        return Canteen::query()->withCount('monitors')->orderBy('name')->get();
    }

    public function create(): void
    {
        $this->reset();
        $this->resetValidation();
        Flux::modal('canteen-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetValidation();
        $canteen = Canteen::findOrFail($id);

        $this->editingId = $canteen->id;
        $this->name = $canteen->name;
        $this->external_id = (string) $canteen->external_id;
        $this->english_external_id = (string) $canteen->english_external_id;

        Flux::modal('canteen-form')->show();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'external_id' => ['required', 'integer', 'min:1'],
            'english_external_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['name' => __('common.name'), 'external_id' => __('admin.canteens.number'), 'english_external_id' => __('admin.canteens.english_number')];
    }

    public function save(): void
    {
        $this->validate();

        $canteen = $this->editingId ? Canteen::findOrFail($this->editingId) : new Canteen;
        $canteen->fill([
            'name' => $this->name,
            'external_id' => (int) $this->external_id,
            'english_external_id' => $this->english_external_id !== '' ? (int) $this->english_external_id : null,
        ]);

        if ($canteen->exists && $canteen->isDirty(['external_id', 'english_external_id'])) {
            $canteen->forceFill(['menu' => null, 'english_menu' => null, 'menu_date' => null, 'fetched_at' => null]);
        }

        $canteen->save();
        $canteen->monitors->each->notify();

        Flux::modal('canteen-form')->close();
        Flux::toast(text: __('common.saved_name', ['name' => $canteen->name]), variant: 'success');
        $this->reset();
    }

    public function fetch(int $id, CanteenMenu $menus): void
    {
        $canteen = Canteen::findOrFail($id);

        try {
            $canteen->refreshMenu($menus);
        } catch (Throwable $e) {
            report($e);
            Flux::toast(text: __('admin.canteens.fetch_failed', ['name' => $canteen->name]), variant: 'danger');

            return;
        }

        Flux::toast(text: trans_choice('admin.canteens.fetched', $canteen->mealCount(), ['name' => $canteen->name]), variant: 'success');
    }

    public function delete(int $id): void
    {
        $canteen = Canteen::findOrFail($id);
        $monitors = $canteen->monitors;
        $canteen->delete();
        $monitors->each->notify();

        Flux::modal('delete-canteen-'.$id)->close();
        Flux::toast(text: __('common.deleted_name', ['name' => $canteen->name]));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('admin.canteens.title') }}</flux:heading>
            <flux:subheading>{{ __('admin.canteens.intro') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('admin.canteens.create') }}</flux:button>
    </div>

    @if ($this->canteens->isEmpty())
        <flux:callout icon="info" :heading="__('admin.canteens.empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('common.canteen') }}</flux:table.column>
                <flux:table.column>{{ __('admin.canteens.number_short') }}</flux:table.column>
                <flux:table.column>{{ __('admin.canteens.english_number_short') }}</flux:table.column>
                <flux:table.column>{{ __('common.today') }}</flux:table.column>
                <flux:table.column>{{ __('common.monitors') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->canteens as $canteen)
                    @php($menu = $canteen->todaysMenu())
                    <flux:table.row :key="$canteen->id">
                        <flux:table.cell variant="strong">{{ $canteen->name }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $canteen->external_id }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $canteen->english_external_id ?? '–' }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($menu === null)
                                <flux:text size="sm">{{ __('admin.canteens.never_fetched') }}</flux:text>
                            @else
                                {{ trans_choice('admin.canteens.meals', $canteen->mealCount()) }}
                                <flux:text size="sm">{{ __('admin.canteens.fetched_at', ['time' => $canteen->fetched_at?->format('H:i')]) }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $canteen->monitors_count }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown>
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $canteen->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="edit({{ $canteen->id }})">{{ __('common.edit') }}</flux:menu.item>
                                    <flux:menu.item icon="refresh-cw" wire:click="fetch({{ $canteen->id }})">{{ __('admin.canteens.fetch') }}</flux:menu.item>
                                    <flux:modal.trigger :name="'delete-canteen-'.$canteen->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'delete-canteen-'.$canteen->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.canteens.delete_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.canteens.delete_text', ['name' => $canteen->name]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $canteen->id }})">{{ __('common.delete') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="canteen-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('admin.canteens.edit') : __('admin.canteens.create') }}</flux:heading>

            <flux:input wire:model="name" :label="__('common.name')" :placeholder="__('admin.canteens.name_example')" required />
            <flux:input wire:model="external_id" type="number" min="1" :label="__('admin.canteens.number')" :description:trailing="__('admin.canteens.number_hint')" required />
            <flux:input wire:model="english_external_id" type="number" min="1" :label="__('admin.canteens.english_number')" :description:trailing="__('admin.canteens.english_number_hint')" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
