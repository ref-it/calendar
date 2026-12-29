<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Menu;
use Flux\Flux;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use AssignsOidcGroups;

    #[Locked]
    public ?int $menuId = null;

    public string $name = '';
    public string $icon = '';
    public string $currency = '€';
    /** @var list<array{key?: int, name: string, sizes: list<array{size: string, price: string}>, special: bool, disabled: bool}> */
    public array $products = [];

    #[Locked]
    public int $lastKey = 0;

    public function mount(?int $menu = null): void
    {
        $this->menuId = $menu;

        if ($this->menu !== null) {
            $this->fillFrom($this->menu);

            return;
        }

        abort_unless($this->user()->isAdmin() || $this->user()->oidcGroups() !== [], 403);
        $this->fillOidcGroups(null, exists: false);
        $this->addProduct();
    }

    public function rendering(View $view): void
    {
        $view->title($this->menu->name ?? __('admin.menus.create'));
    }

    #[Computed]
    public function menu(): ?Menu
    {
        return $this->menuId === null ? null : Menu::manageableBy($this->user())->findOrFail($this->menuId);
    }

    private function fillFrom(Menu $menu): void
    {
        $this->fillOidcGroups($menu->oidc_groups, exists: true);
        $this->name = $menu->name;
        $this->icon = (string) $menu->icon;
        $this->currency = $menu->currency;
        $this->products = array_map(fn (array $product) => [
            'key' => ++$this->lastKey,
            'name' => $product['name'],
            'sizes' => array_map(fn (array $size) => ['size' => $size['size'] ?? '', 'price' => $size['price']], $product['sizes']),
            'special' => (bool) ($product['special'] ?? false),
            'disabled' => (bool) ($product['disabled'] ?? false),
        ], $menu->products);
    }

    /** Neue Produkte übernehmen die Größen des letzten, sie sind auf einer Karte meist gleich. */
    public function addProduct(): void
    {
        $last = $this->products === [] ? [] : $this->products[array_key_last($this->products)]['sizes'];
        $sizes = array_values(array_filter(array_column($last, 'size'), fn ($size) => (string) $size !== ''));

        $this->products[] = [
            'key' => ++$this->lastKey,
            'name' => '',
            'sizes' => array_map(fn (string $size) => ['size' => $size, 'price' => ''], $sizes ?: ['']),
            'special' => false,
            'disabled' => false,
        ];
    }

    public function addSize(int $index): void
    {
        if (isset($this->products[$index])) {
            $this->products[$index]['sizes'][] = ['size' => '', 'price' => ''];
        }
    }

    public function removeSize(int $index, int $size): void
    {
        if (isset($this->products[$index]['sizes'][$size]) && count($this->products[$index]['sizes']) > 1) {
            unset($this->products[$index]['sizes'][$size]);
            $this->products[$index]['sizes'] = array_values($this->products[$index]['sizes']);
            $this->resetValidation();
        }
    }

    public function removeProduct(int $index): void
    {
        unset($this->products[$index]);
        $this->products = array_values($this->products);
        $this->resetValidation();
    }

    public function reorderProduct(int $index, int $position): void
    {
        if (isset($this->products[$index])) {
            $moved = array_splice($this->products, $index, 1);
            array_splice($this->products, max(0, $position), 0, $moved);
            $this->resetValidation();
        }
    }

    public function toggleProduct(int $index, string $option): void
    {
        if (isset($this->products[$index]) && in_array($option, ['special', 'disabled'], true)) {
            $this->products[$index][$option] = ! ($this->products[$index][$option] ?? false);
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
            'products.*' => ['array:key,name,sizes,special,disabled'],
            'products.*.name' => ['required', 'string', 'max:191'],
            'products.*.sizes' => ['required', 'array', 'list', 'max:20'],
            'products.*.sizes.*' => ['array:size,price'],
            'products.*.sizes.*.size' => ['nullable', 'string', 'max:20'],
            'products.*.sizes.*.price' => ['required', 'string', 'max:20'],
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
            'products.*.sizes' => __('admin.menus.sizes'),
            'products.*.sizes.*.size' => __('admin.menus.size'),
            'products.*.sizes.*.price' => __('common.price'),
        ]);

        $menu = $this->menu ?? new Menu;
        $menu->fill([
            'name' => $this->name,
            'oidc_groups' => $this->resolveOidcGroups($menu->oidc_groups),
            'icon' => $this->icon ?: null,
            'currency' => trim($this->currency),
            'products' => array_map(fn (array $product) => array_filter([
                'name' => trim($product['name']),
                'sizes' => array_map(fn (array $size) => array_filter([
                    'size' => trim((string) ($size['size'] ?? '')),
                    'price' => trim($size['price']),
                ], fn (string $value) => $value !== ''), $product['sizes']),
                'special' => (bool) ($product['special'] ?? false),
                'disabled' => (bool) ($product['disabled'] ?? false),
            ], fn ($value) => $value !== '' && $value !== false), $this->products),
        ])->save();

        Flux::toast(text: __('common.saved_name', ['name' => $menu->name]), variant: 'success');

        if ($this->menuId === null) {
            $this->redirectRoute('admin.menus.edit', ['menu' => $menu->id], navigate: true);

            return;
        }

        unset($this->menu);
        $this->fillFrom($this->menu);
    }
}; ?>

<div class="space-y-6">
    @assets
        @vite('resources/css/fontawesome.css')
    @endassets

    <flux:heading size="xl" level="1" class="[overflow-wrap:anywhere]">{{ $this->menu->name ?? __('admin.menus.create') }}</flux:heading>

    <form wire:submit="save" class="space-y-8">
        <div class="grid items-start gap-4 md:grid-cols-[2fr_2fr_7rem]">
            <flux:input wire:model="name" :label="__('common.name')" :placeholder="__('common.example_cocktails')" required />
            <div>
                <div class="flex items-end gap-4">
                    <flux:input wire:model.live.debounce.300ms="icon" :label="__('common.icon')" placeholder="martini-glass-citrus" class="flex-1" />
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-zinc-200 text-xl dark:border-zinc-600">
                        <i class="fa-solid fa-{{ preg_match('/^[a-z0-9-]+$/', $icon) ? $icon : 'table-list' }}" aria-hidden="true"></i>
                    </div>
                </div>
                <flux:text size="sm" class="mt-2">{{ __('common.icon_hint') }}</flux:text>
                <flux:button class="mt-3" size="sm" icon="external-link" href="https://fontawesome.com/search?ic=free&s=solid" target="_blank" rel="noopener">{{ __('common.browse_icons') }}</flux:button>
            </div>
            <flux:input wire:model="currency" :label="__('admin.menus.currency')" maxlength="5" required />
        </div>

        <div class="space-y-3">
            <div>
                <flux:heading size="lg" level="2">{{ __('admin.menus.products') }}</flux:heading>
                <flux:text class="mt-1">{{ __('admin.menus.products_hint') }}</flux:text>
            </div>

            <flux:error name="products" />

            @if ($products !== [])
                @php($columns = 'grid min-w-0 flex-1 grid-cols-[1fr_1fr_2.5rem] items-start gap-3 md:grid-cols-[minmax(0,1fr)_6rem_6rem_2.5rem] xl:grid-cols-[minmax(0,1fr)_9rem_9rem_2.5rem]')
                <div class="rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <div class="hidden gap-3 border-b border-zinc-200 px-3 py-2 text-sm font-medium text-zinc-800 md:flex dark:border-zinc-700 dark:text-white" aria-hidden="true">
                        <span class="w-5"></span>
                        <div class="{{ $columns }}">
                            <span>{{ __('admin.menus.product') }}</span>
                            <span>{{ __('admin.menus.size') }}</span>
                            <span>{{ __('common.price') }}</span>
                        </div>
                        <span class="w-32"></span>
                    </div>

                    <div wire:sort="reorderProduct" class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($products as $index => $product)
                            @php($special = $product['special'] ?? false)
                            @php($hidden = $product['disabled'] ?? false)
                            <div wire:key="product-{{ $index }}-{{ $product['key'] ?? 'new' }}" wire:sort:item="{{ $index }}" role="group" aria-label="{{ __('admin.menus.product_number', ['number' => $index + 1]) }}"
                                 class="relative flex flex-wrap items-start gap-3 bg-white p-3 first:rounded-t-lg last:rounded-b-lg md:flex-nowrap md:py-2 dark:bg-zinc-800">
                                <span wire:sort:handle class="flex h-10 w-5 cursor-grab touch-none items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing max-md:mt-7 dark:hover:text-zinc-200" title="{{ __('common.drag') }}">
                                    <flux:icon name="grip-vertical" class="size-5" />
                                </span>
                                <div @class([$columns, 'md:[&_[data-flux-label]]:sr-only', 'opacity-60' => $hidden])
                                    @if ($loop->last && ! $loop->first && $product['name'] === '') x-data x-init="$el.querySelector('input').focus()" @endif>
                                    <div class="max-md:col-span-full">
                                        <flux:input wire:model="products.{{ $index }}.name" :label="__('admin.menus.product')" :placeholder="__('admin.menus.product_example')" required />
                                    </div>
                                    @foreach ($product['sizes'] ?? [] as $number => $size)
                                        <div wire:key="size-{{ $number }}" class="contents" @if (! $loop->first && $size['size'] === '') x-data x-init="$el.querySelector('input').focus()" @endif>
                                            <div class="col-start-1 md:col-start-2">
                                                <flux:input wire:model="products.{{ $index }}.sizes.{{ $number }}.size" :label="__('admin.menus.size')" placeholder="0,3 l" maxlength="20" />
                                            </div>
                                            <flux:input wire:model="products.{{ $index }}.sizes.{{ $number }}.price" :label="__('common.price')" placeholder="6,50" maxlength="20" required />
                                            @if ($loop->first)
                                                <flux:button variant="ghost" icon="plus" wire:click="addSize({{ $index }})" :tooltip="__('admin.menus.add_size')" :aria-label="__('admin.menus.add_size')" class="max-md:mt-7 text-zinc-400!" />
                                            @else
                                                <flux:button variant="ghost" icon="x" wire:click="removeSize({{ $index }}, {{ $number }})" :tooltip="__('admin.menus.remove_size')" :aria-label="__('admin.menus.remove_size')" class="max-md:mt-7 text-zinc-400!" />
                                            @endif
                                        </div>
                                    @endforeach
                                    @error("products.{$index}.sizes")
                                        <div class="col-span-full"><flux:error name="products.{{ $index }}.sizes" /></div>
                                    @enderror
                                </div>
                                <div class="flex w-32 justify-end gap-1 max-md:w-full">
                                    <flux:button variant="ghost" icon="star" wire:click="toggleProduct({{ $index }}, 'special')" :tooltip="__('admin.menus.highlight')" :aria-label="__('admin.menus.highlight')" :aria-pressed="$special ? 'true' : 'false'"
                                        :class="$special ? 'text-amber-500! [&_svg]:fill-current' : 'text-zinc-400!'" />
                                    <flux:button variant="ghost" :icon="$hidden ? 'eye-off' : 'eye'" wire:click="toggleProduct({{ $index }}, 'disabled')" :tooltip="$hidden ? __('admin.menus.show') : __('admin.menus.hide')" :aria-label="$hidden ? __('admin.menus.show') : __('admin.menus.hide')" />
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $product['name'] ?: __('admin.menus.product_number', ['number' => $index + 1])])" />
                                        <flux:menu>
                                            @unless ($loop->first)
                                                <flux:menu.item icon="arrow-up" wire:click="reorderProduct({{ $index }}, {{ $index - 1 }})">{{ __('common.move_up') }}</flux:menu.item>
                                            @endunless
                                            @unless ($loop->last)
                                                <flux:menu.item icon="arrow-down" wire:click="reorderProduct({{ $index }}, {{ $index + 1 }})">{{ __('common.move_down') }}</flux:menu.item>
                                            @endunless
                                            <flux:menu.item icon="trash" variant="danger" wire:click="removeProduct({{ $index }})">{{ __('common.remove') }}</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <flux:button icon="plus" wire:click="addProduct">{{ __('admin.menus.add_product') }}</flux:button>
        </div>

        @include('partials.admin.oidc-groups')

        <div class="flex">
            <flux:button type="submit" variant="primary" icon="save" class="ms-auto">{{ __('common.save') }}</flux:button>
        </div>
    </form>
</div>
