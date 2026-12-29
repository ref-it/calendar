<flux:sidebar collapsible="mobile" class="flex h-full w-[22rem]! grow flex-col gap-0! bg-zinc-100 p-0! dark:bg-zinc-800">
    <flux:sidebar.header class="z-10 flex h-[4rem] shrink-0 items-center border-b border-r border-zinc-200 border-r-zinc-300 bg-zinc-100 px-6 lg:border-r-0 dark:border-zinc-700 dark:border-r-zinc-700 dark:bg-zinc-800">
        <a href="{{ route('dashboard') }}" class="flex h-full flex-1 items-center justify-start lg:justify-center" wire:navigate>
            @include('partials.brand')
        </a>
        <flux:sidebar.collapse class="lg:hidden" />
    </flux:sidebar.header>

    <flux:sidebar.nav class="grow overflow-y-auto border-r border-zinc-200 px-6 py-4 dark:border-zinc-700">
        <div class="mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('common.calendar') }}</div>
        <flux:sidebar.item icon="house" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
            {{ __('admin.dashboard.title') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="calendar-days" :href="route('admin.events')" :current="request()->routeIs('admin.events*')" wire:navigate>
            {{ __('common.events') }}
        </flux:sidebar.item>

        @can('admin')
            <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('common.admin') }}</div>
            <flux:sidebar.item icon="users" :href="route('admin.groups')" :current="request()->routeIs('admin.groups*')" wire:navigate>
                {{ __('common.groups') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="map-pin" :href="route('admin.locations')" :current="request()->routeIs('admin.locations')" wire:navigate>
                {{ __('common.locations') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="tags" :href="route('admin.tags')" :current="request()->routeIs('admin.tags')" wire:navigate>
                {{ __('common.tags') }}
            </flux:sidebar.item>
        @endcan

        <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('common.monitors') }}</div>
        <flux:sidebar.item icon="monitor" :href="route('admin.monitors')" :current="request()->routeIs('admin.monitors*')" wire:navigate>
            {{ __('common.monitors') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="images" :href="route('admin.slides')" :current="request()->routeIs('admin.slides')" wire:navigate>
            {{ __('admin.slides.title') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="utensils" :href="route('admin.canteens')" :current="request()->routeIs('admin.canteens')" wire:navigate>
                {{ __('admin.canteens.title') }}
            </flux:sidebar.item>
        @endcan
        <flux:sidebar.item icon="martini" :href="route('admin.menus')" :current="request()->routeIs('admin.menus*')" wire:navigate>
            {{ __('common.drinks_menus') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="shapes" :href="route('admin.monitor-icons')" :current="request()->routeIs('admin.monitor-icons')" wire:navigate>
                {{ __('admin.icons.title') }}
            </flux:sidebar.item>
        @endcan

        <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('admin.publishing') }}</div>
        <flux:sidebar.item icon="code-xml" :href="route('admin.embed')" :current="request()->routeIs('admin.embed')" wire:navigate>
            {{ __('admin.embed.title') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="mail" :href="route('admin.newsletter')" :current="request()->routeIs('admin.newsletter')" wire:navigate>
                {{ __('common.newsletter') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="scale" :href="route('admin.legal')" :current="request()->routeIs('admin.legal')" wire:navigate>
                {{ __('admin.legal.title') }}
            </flux:sidebar.item>
        @endcan
    </flux:sidebar.nav>
</flux:sidebar>
