<?php

use App\Models\Canteen;
use App\Services\Monitors\CanteenMenu;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Mensen')] class extends Component {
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
        return ['name' => 'Name', 'external_id' => 'Mensa-Nummer', 'english_external_id' => 'Englische Mensa-Nummer'];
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
        Flux::toast(text: __('„:name“ gespeichert.', ['name' => $canteen->name]), variant: 'success');
        $this->reset();
    }

    public function fetch(int $id, CanteenMenu $menus): void
    {
        $canteen = Canteen::findOrFail($id);

        try {
            $canteen->refreshMenu($menus);
        } catch (Throwable $e) {
            report($e);
            Flux::toast(text: __('Der Speiseplan von „:name“ konnte nicht abgerufen werden.', ['name' => $canteen->name]), variant: 'danger');

            return;
        }

        Flux::toast(text: trans_choice('{0} Heute gibt es in „:name“ keine Essen.|{1} 1 Essen in „:name“ abgerufen.|[2,*] :count Essen in „:name“ abgerufen.', $canteen->mealCount(), ['name' => $canteen->name]), variant: 'success');
    }

    public function delete(int $id): void
    {
        $canteen = Canteen::findOrFail($id);
        $monitors = $canteen->monitors;
        $canteen->delete();
        $monitors->each->notify();

        Flux::modal('delete-canteen-'.$id)->close();
        Flux::toast(text: __('„:name“ gelöscht.', ['name' => $canteen->name]));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Mensen') }}</flux:heading>
            <flux:subheading>{{ __('Speisepläne des Studierendenwerks Thüringen, die auf den Monitoren angezeigt werden können. Sie werden alle 30 Minuten automatisch abgerufen.') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neue Mensa') }}</flux:button>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Mensa') }}</flux:table.column>
            <flux:table.column>{{ __('Nummer') }}</flux:table.column>
            <flux:table.column>{{ __('Englische Nummer') }}</flux:table.column>
            <flux:table.column>{{ __('Heute') }}</flux:table.column>
            <flux:table.column>{{ __('Monitore') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->canteens as $canteen)
                @php($menu = $canteen->todaysMenu())
                <flux:table.row :key="$canteen->id">
                    <flux:table.cell variant="strong">{{ $canteen->name }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $canteen->external_id }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $canteen->english_external_id ?? '–' }}</flux:table.cell>
                    <flux:table.cell>
                        @if ($menu === null)
                            <flux:text size="sm">{{ __('noch nicht abgerufen') }}</flux:text>
                        @else
                            {{ trans_choice('{0} keine Essen|{1} 1 Essen|[2,*] :count Essen', $canteen->mealCount()) }}
                            <flux:text size="sm">{{ __('Stand :time Uhr', ['time' => $canteen->fetched_at?->format('H:i')]) }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>{{ $canteen->monitors_count }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $canteen->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $canteen->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                <flux:menu.item icon="refresh-cw" wire:click="fetch({{ $canteen->id }})">{{ __('Speiseplan jetzt abrufen') }}</flux:menu.item>
                                <flux:modal.trigger :name="'delete-canteen-'.$canteen->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'delete-canteen-'.$canteen->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Mensa löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('„:name“ wird von allen Monitoren entfernt.', ['name' => $canteen->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $canteen->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Mensa angelegt.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="canteen-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Mensa bearbeiten') : __('Neue Mensa') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" :placeholder="__('Mensa Ehrenberg')" required />
            <flux:input wire:model="external_id" type="number" min="1" :label="__('Mensa-Nummer')" :description:trailing="__('Die Nummer aus der Speiseplan-Seite des Studierendenwerks, z. B. 46 für die Mensa Ehrenberg in Ilmenau.')" required />
            <flux:input wire:model="english_external_id" type="number" min="1" :label="__('Englische Mensa-Nummer')" :description:trailing="__('Die Nummer aus der englischen Speiseplan-Seite, z. B. 597 für die Mensa Ehrenberg. Englische Monitore zeigen dann den englischen Speiseplan, sonst den deutschen.')" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
