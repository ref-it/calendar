<flux:navbar class="z-10 flex h-[4rem] shrink-0 items-center gap-x-4 border-b border-zinc-200 bg-zinc-100 px-4 sm:gap-x-6 sm:px-6 lg:px-8 dark:border-zinc-700 dark:bg-zinc-800 print:hidden">
    <flux:sidebar.toggle class="lg:hidden" icon="menu" />

    <div class="hidden md:inline">
        <flux:breadcrumbs class="breadcrumbs">
            <flux:breadcrumbs.item :href="route('dashboard')" :title="__('admin.dashboard.title')" wire:navigate>
                <flux:icon.house variant="mini" class="text-zinc-600! dark:text-white!" />
            </flux:breadcrumbs.item>
            @foreach (['admin.events' => __('common.events'), 'admin.groups' => __('common.groups'), 'admin.monitors' => __('common.monitors'), 'admin.menus' => __('common.drinks_menus')] as $parent => $label)
                @if (request()->routeIs("{$parent}.*"))
                    <flux:breadcrumbs.item :href="route($parent)" wire:navigate>{{ $label }}</flux:breadcrumbs.item>
                @endif
            @endforeach
            @if (filled($title ?? null) && ! request()->routeIs('dashboard'))
                <flux:breadcrumbs.item>{{ $title }}</flux:breadcrumbs.item>
            @endif
        </flux:breadcrumbs>
    </div>

    <div class="ms-auto flex items-center gap-x-4">
        {{-- Info-Menü mit den rechtlichen Seiten, wie im öffentlichen Bereich --}}
        @if (\App\Models\LegalText::menu())
            <flux:dropdown position="bottom" align="end">
                <flux:button icon="info" variant="ghost" :tooltip="__('common.info')" :aria-label="__('common.info')" />
                <flux:navmenu class="w-64">
                    @include('partials.info-menu')
                </flux:navmenu>
            </flux:dropdown>
        @endif

        <flux:dropdown>
            <flux:profile :chevron="false" :avatar:name="auth()->user()->name" />

            <flux:navmenu class="w-64">
                <div class="px-2 py-1.5" role="none">
                    <p class="truncate font-semibold text-zinc-800 dark:text-white" role="none">{{ auth()->user()->name }}</p>
                    <p class="truncate text-sm text-zinc-500 dark:text-zinc-400" role="none">{{ auth()->user()->email }}</p>
                </div>

                <flux:navmenu.separator />

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <flux:navmenu.item as="button" type="submit" icon="log-out" class="w-full">{{ __('common.log_out') }}</flux:navmenu.item>
                </form>
            </flux:navmenu>
        </flux:dropdown>
    </div>
</flux:navbar>
