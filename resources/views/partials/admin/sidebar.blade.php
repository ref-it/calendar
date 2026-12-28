<flux:sidebar collapsible="mobile" class="flex h-full w-[22rem]! grow flex-col gap-0! bg-zinc-100 p-0! dark:bg-zinc-800">
    <flux:sidebar.header class="z-10 flex h-[4rem] shrink-0 items-center border-b border-r border-zinc-200 border-r-zinc-300 bg-zinc-100 px-6 lg:border-r-0 dark:border-zinc-700 dark:border-r-zinc-700 dark:bg-zinc-800">
        <a href="{{ route('dashboard') }}" class="flex h-full flex-1 items-center justify-start lg:justify-center" wire:navigate>
            @include('partials.brand')
        </a>
        <flux:sidebar.collapse class="lg:hidden" />
    </flux:sidebar.header>

    <flux:sidebar.nav class="grow overflow-y-auto border-r border-zinc-200 px-6 py-4 dark:border-zinc-700">
        <div class="mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Kalender') }}</div>
        <flux:sidebar.item icon="house" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
            {{ __('Übersicht') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="calendar-days" :href="route('admin.events')" :current="request()->routeIs('admin.events')" wire:navigate>
            {{ __('Termine') }}
        </flux:sidebar.item>

        @can('admin')
            <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Verwaltung') }}</div>
            <flux:sidebar.item icon="users" :href="route('admin.groups')" :current="request()->routeIs('admin.groups')" wire:navigate>
                {{ __('Gruppen') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="map-pin" :href="route('admin.locations')" :current="request()->routeIs('admin.locations')" wire:navigate>
                {{ __('Orte') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="tags" :href="route('admin.tags')" :current="request()->routeIs('admin.tags')" wire:navigate>
                {{ __('Tags') }}
            </flux:sidebar.item>
        @endcan

        <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Monitore') }}</div>
        <flux:sidebar.item icon="monitor" :href="route('admin.monitors')" :current="request()->routeIs('admin.monitors')" wire:navigate>
            {{ __('Monitore') }}
        </flux:sidebar.item>
        <flux:sidebar.item icon="images" :href="route('admin.slides')" :current="request()->routeIs('admin.slides')" wire:navigate>
            {{ __('Bilder und Videos') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="utensils" :href="route('admin.canteens')" :current="request()->routeIs('admin.canteens')" wire:navigate>
                {{ __('Mensen') }}
            </flux:sidebar.item>
        @endcan
        <flux:sidebar.item icon="martini" :href="route('admin.menus')" :current="request()->routeIs('admin.menus')" wire:navigate>
            {{ __('Getränkekarten') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="shapes" :href="route('admin.monitor-icons')" :current="request()->routeIs('admin.monitor-icons')" wire:navigate>
                {{ __('Termin-Icons') }}
            </flux:sidebar.item>
        @endcan

        <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Veröffentlichung') }}</div>
        <flux:sidebar.item icon="code-xml" :href="route('admin.embed')" :current="request()->routeIs('admin.embed')" wire:navigate>
            {{ __('Einbetten') }}
        </flux:sidebar.item>
        @can('admin')
            <flux:sidebar.item icon="mail" :href="route('admin.newsletter')" :current="request()->routeIs('admin.newsletter')" wire:navigate>
                {{ __('Newsletter') }}
            </flux:sidebar.item>
            <flux:sidebar.item icon="scale" :href="route('admin.legal')" :current="request()->routeIs('admin.legal')" wire:navigate>
                {{ __('Rechtliches') }}
            </flux:sidebar.item>
        @endcan
    </flux:sidebar.nav>
</flux:sidebar>
