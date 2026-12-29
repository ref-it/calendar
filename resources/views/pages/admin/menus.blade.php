<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Menu;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('common.drinks_menus')] class extends Component {
    use AssignsOidcGroups;

    public ?int $editingId = null;

    public string $name = '';
    public string $icon = '';
    public string $currency = '€';
    /** @var list<array{name: string, size: string, price: string, size2: string, price2: string, special: bool, disabled: bool}> */
    public array $products = [];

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

    public function create(): void
    {
        $this->resetForm();
        $this->fillOidcGroups(null, exists: false);
        $this->addProduct();
        Flux::modal('menu-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $menu = Menu::manageableBy($this->user())->findOrFail($id);

        $this->editingId = $menu->id;
        $this->fillOidcGroups($menu->oidc_groups, exists: true);
        $this->name = $menu->name;
        $this->icon = (string) $menu->icon;
        $this->currency = $menu->currency;
        $this->products = array_map(fn (array $product) => [
            'name' => $product['name'],
            'size' => $product['size'] ?? '',
            'price' => $product['price'],
            'size2' => $product['size2'] ?? '',
            'price2' => $product['price2'] ?? '',
            'special' => (bool) ($product['special'] ?? false),
            'disabled' => (bool) ($product['disabled'] ?? false),
        ], $menu->products);

        Flux::modal('menu-form')->show();
    }

    public function addProduct(): void
    {
        $this->products[] = ['name' => '', 'size' => '', 'price' => '', 'size2' => '', 'price2' => '', 'special' => false, 'disabled' => false];
    }

    public function removeProduct(int $index): void
    {
        unset($this->products[$index]);
        $this->products = array_values($this->products);
    }

    public function moveProduct(int $index, int $direction): void
    {
        $target = $index + $direction;

        if (isset($this->products[$index], $this->products[$target])) {
            [$this->products[$index], $this->products[$target]] = [$this->products[$target], $this->products[$index]];
        }
    }

    public function save(): void
    {
        $this->icon = (string) preg_replace('/^(fa-solid\s+)?fa-/', '', trim($this->icon));

        $this->validate([
            ...$this->oidcGroupRules(),
            'name' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9-]+$/'],
            'currency' => ['required', 'string', 'max:5'],
            'products' => ['array', 'min:1', 'max:100'],
            'products.*' => ['array:name,size,price,size2,price2,special,disabled'],
            'products.*.name' => ['required', 'string', 'max:191'],
            'products.*.price' => ['required', 'string', 'max:20'],
            'products.*.size' => ['nullable', 'string', 'max:20'],
            'products.*.price2' => ['nullable', 'required_with:products.*.size2', 'string', 'max:20'],
            'products.*.size2' => ['nullable', 'string', 'max:20'],
            'products.*.special' => ['boolean'],
            'products.*.disabled' => ['boolean'],
        ], [], [
            'name' => __('common.name'),
            'oidc_groups' => __('admin.oidc.groups'),
            'oidc_group_choices' => __('admin.oidc.managed_by'),
            'icon' => __('common.icon'),
            'currency' => __('admin.menus.currency'),
            'products' => __('admin.menus.products'),
            'products.*.name' => __('admin.menus.product'),
            'products.*.price' => __('common.price'),
            'products.*.size' => __('admin.menus.size'),
            'products.*.price2' => __('admin.menus.price2'),
            'products.*.size2' => __('admin.menus.size2'),
        ]);

        $menu = $this->editingId ? Menu::manageableBy($this->user())->findOrFail($this->editingId) : new Menu;
        $menu->fill([
            'name' => $this->name,
            'oidc_groups' => $this->resolveOidcGroups($menu->oidc_groups),
            'icon' => $this->icon ?: null,
            'currency' => trim($this->currency),
            'products' => array_map(fn (array $product) => array_filter([
                'name' => trim($product['name']),
                'size' => trim((string) ($product['size'] ?? '')),
                'price' => trim($product['price']),
                'size2' => trim((string) ($product['size2'] ?? '')),
                'price2' => trim((string) ($product['price2'] ?? '')),
                'special' => (bool) ($product['special'] ?? false),
                'disabled' => (bool) ($product['disabled'] ?? false),
            ], fn ($value) => $value !== '' && $value !== false), $this->products),
        ])->save();

        Flux::modal('menu-form')->close();
        Flux::toast(text: __('common.saved_name', ['name' => $menu->name]), variant: 'success');
        $this->resetForm();
    }

    public function delete(int $id): void
    {
        $menu = Menu::manageableBy($this->user())->findOrFail($id);
        $menu->delete();

        Flux::modal('delete-menu-'.$id)->close();
        Flux::toast(text: __('common.deleted_name', ['name' => $menu->name]));
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetValidation();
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
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('admin.menus.create') }}</flux:button>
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
                        <flux:table.cell variant="strong">{{ $menu->name }}</flux:table.cell>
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
                                    <flux:menu.item icon="pencil" wire:click="edit({{ $menu->id }})">{{ __('common.edit') }}</flux:menu.item>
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

    <flux:modal name="menu-form" class="w-full md:w-[48rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('admin.menus.edit') : __('admin.menus.create') }}</flux:heading>

            <flux:input wire:model="name" :label="__('common.name')" :placeholder="__('common.example_cocktails')" required />

            <div class="grid items-start gap-4 sm:grid-cols-[1fr_8rem]">
                <div>
                    <div class="flex items-end gap-4">
                        <flux:input wire:model.live.debounce.300ms="icon" :label="__('common.icon')" placeholder="martini-glass-citrus" class="flex-1" />
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
                            <i class="fa-solid fa-{{ preg_match('/^[a-z0-9-]+$/', $icon) ? $icon : 'table-list' }}" aria-hidden="true"></i>
                        </div>
                    </div>
                    <flux:text size="sm" class="mt-2">
                        {{ __('common.icon_hint') }}
                        <flux:link href="https://fontawesome.com/search?ic=free&s=solid" target="_blank" rel="noopener">{{ __('common.browse_icons') }}</flux:link>
                    </flux:text>
                </div>
                <flux:input wire:model="currency" :label="__('admin.menus.currency')" maxlength="5" required />
            </div>

            @include('partials.admin.oidc-groups')

            <flux:separator :text="__('admin.menus.products')" />

            <flux:error name="products" />

            <div class="space-y-3">
                @foreach ($products as $index => $product)
                    <div wire:key="product-{{ $index }}" @class(['space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-600', 'opacity-60' => $product['disabled'] ?? false])>
                        <div class="flex items-end gap-2">
                            <flux:input wire:model="products.{{ $index }}.name" :label="__('admin.menus.product')" :placeholder="__('admin.menus.product_example')" class="flex-1" required />
                            <flux:button size="sm" variant="ghost" icon="arrow-up" wire:click="moveProduct({{ $index }}, -1)" :disabled="$loop->first" :aria-label="__('common.move_up')" class="mb-1" />
                            <flux:button size="sm" variant="ghost" icon="arrow-down" wire:click="moveProduct({{ $index }}, 1)" :disabled="$loop->last" :aria-label="__('common.move_down')" class="mb-1" />
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeProduct({{ $index }})" :aria-label="__('common.remove')" class="mb-1" />
                        </div>
                        <div class="grid items-start gap-3 grid-cols-2 sm:grid-cols-4">
                            <flux:input wire:model="products.{{ $index }}.size" :label="__('admin.menus.size')" :placeholder="__('admin.menus.size_example')" maxlength="20" />
                            <flux:input wire:model="products.{{ $index }}.price" :label="__('common.price')" :placeholder="__('admin.menus.price_example')" maxlength="20" required />
                            <flux:input wire:model="products.{{ $index }}.size2" :label="__('admin.menus.size2')" :placeholder="__('admin.menus.size2_example')" maxlength="20" />
                            <flux:input wire:model="products.{{ $index }}.price2" :label="__('admin.menus.price2')" maxlength="20" />
                        </div>
                        <div class="flex flex-wrap gap-6">
                            <flux:checkbox wire:model="products.{{ $index }}.special" :label="__('admin.menus.highlight')" />
                            <flux:checkbox wire:model.live="products.{{ $index }}.disabled" :label="__('admin.menus.hide')" />
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex gap-2">
                <flux:button variant="filled" icon="plus" wire:click="addProduct">{{ __('admin.menus.add_product') }}</flux:button>
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
