<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Models\Menu;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('common.drinks_menus')] class extends Component {
    /**
     * @return Collection<int, Menu>
     */
    #[Computed]
    public function menus(): Collection
    {
        return Menu::query()
            ->manageableBy($this->user())
            ->withCount(['events as upcoming_events_count' => fn ($q) => $q->where('ends_at', '>', now())])
            ->orderBy('name')
            ->get();
    }

    public function delete(int $id): void
    {
        $menu = Menu::manageableBy($this->user())->findOrFail($id);
        $menu->delete();

        Flux::modal('delete-menu-'.$id)->close();
        Flux::toast(text: __('common.deleted_name', ['name' => $menu->name]));
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }
}; ?>

<div class="space-y-6">
    @assets
        @vite('resources/css/fontawesome.css')
    @endassets

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('common.drinks_menus') }}</flux:heading>
            <flux:subheading>{{ __('admin.menus.intro') }}</flux:subheading>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->oidcGroups() !== [])
            <flux:button :href="route('admin.menus.create')" wire:navigate variant="primary" icon="plus">{{ __('admin.menus.create') }}</flux:button>
        @endif
    </div>

    @if ($this->menus->isEmpty())
        <flux:callout icon="info" :heading="__('admin.menus.empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-16">{{ __('common.icon') }}</flux:table.column>
                <flux:table.column>{{ __('admin.menus.menu') }}</flux:table.column>
                <flux:table.column>{{ __('admin.menus.products') }}</flux:table.column>
                <flux:table.column>{{ __('admin.menus.upcoming_events') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->menus as $menu)
                    <flux:table.row :key="$menu->id">
                        <flux:table.cell>
                            <span class="flex size-10 items-center justify-center rounded-lg bg-zinc-100 text-lg dark:bg-zinc-700">
                                <i class="fa-solid fa-{{ $menu->icon ?? 'table-list' }}" aria-hidden="true"></i>
                            </span>
                        </flux:table.cell>
                        <flux:table.cell>
                            <a href="{{ route('admin.menus.edit', $menu) }}" wire:navigate class="font-medium text-zinc-800 hover:underline dark:text-white">{{ $menu->name }}</a>
                        </flux:table.cell>
                        <flux:table.cell>
                            {{ count($menu->visibleProducts()) }}
                            @if (($hidden = count($menu->products) - count($menu->visibleProducts())) > 0)
                                <span class="text-zinc-500">· {{ trans_choice('admin.menus.hidden', $hidden) }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $menu->upcoming_events_count }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown>
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $menu->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" :href="route('admin.menus.edit', $menu)" wire:navigate>{{ __('common.edit') }}</flux:menu.item>
                                    <flux:modal.trigger :name="'delete-menu-'.$menu->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'delete-menu-'.$menu->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.menus.delete_heading', ['name' => $menu->name]) }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.menus.delete_text') }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $menu->id }})">{{ __('common.delete') }}</flux:button>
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
