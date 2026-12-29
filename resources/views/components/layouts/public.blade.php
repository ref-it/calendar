@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @php($scripts = ['resources/js/calendar.js'])
        @include('partials.calendar-texts')
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-900">
        {{-- Navigation auf schmalen Bildschirmen --}}
        <flux:sidebar collapsible="mobile" class="w-[18rem]! gap-0! bg-zinc-100 p-0! lg:hidden! dark:bg-zinc-800">
            <flux:sidebar.header class="flex h-[4rem] shrink-0 items-center border-b border-zinc-200 ps-6 pe-3 dark:border-zinc-700">
                <a href="{{ route('home') }}" class="flex h-full min-w-0 flex-1 items-center hyphens-auto [overflow-wrap:anywhere] **:text-base! **:leading-snug!" wire:navigate>
                    @include('partials.brand')
                </a>
                <flux:sidebar.collapse />
            </flux:sidebar.header>

            <flux:sidebar.nav class="grow overflow-y-auto px-6 py-4">
                <flux:sidebar.item icon="calendar-days" :href="route('home')" :current="request()->routeIs('home', 'events.show')" wire:navigate>{{ __('common.calendar') }}</flux:sidebar.item>
                <flux:sidebar.item icon="users" :href="route('groups.index')" :current="request()->routeIs('groups.*')" wire:navigate>{{ __('common.groups') }}</flux:sidebar.item>
                <flux:sidebar.item icon="map-pin" :href="route('locations.index')" :current="request()->routeIs('locations.*')" wire:navigate>{{ __('common.locations') }}</flux:sidebar.item>
                @if (config('calendar.newsletter.enabled'))
                    <flux:sidebar.item icon="mail" :href="route('newsletter')" :current="request()->routeIs('newsletter*')" wire:navigate>{{ __('common.newsletter') }}</flux:sidebar.item>
                @endif

                <flux:sidebar.item icon="settings" :href="route('dashboard')">{{ __('common.admin') }}</flux:sidebar.item>

                @if ($legalLinks = \App\Models\LegalText::menu())
                    <div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('common.info') }}</div>
                    @foreach ($legalLinks as $link)
                        <flux:sidebar.item icon="scale" :href="$link['url']" :current="url()->current() === $link['url']">{{ $link['label'] }}</flux:sidebar.item>
                    @endforeach
                @endif

                @include('partials.locale-switch')
            </flux:sidebar.nav>
        </flux:sidebar>

        {{-- Der Kalender hat auf schmalen Bildschirmen einen eigenen Kopf (partials/mobile-bar) --}}
        <flux:navbar class="{{ request()->routeIs('home') ? 'max-md:hidden!' : '' }} sticky top-0 z-20 flex h-[4rem] shrink-0 items-center border-b border-zinc-200 bg-zinc-100 px-4 sm:px-6 lg:px-8 dark:border-zinc-700 dark:bg-zinc-800 print:hidden">
            {{-- Inhalt so breit wie die Seiten (max-w-7xl) --}}
            <div class="mx-auto flex h-full w-full max-w-7xl items-center gap-x-4 sm:gap-x-6">
                <flux:sidebar.toggle class="lg:hidden" icon="menu" :aria-label="__('common.menu')" />

                <a href="{{ route('home') }}" class="flex h-full items-center" wire:navigate>
                    @include('partials.brand')
                </a>

                <div class="ms-auto flex items-center gap-x-2 lg:gap-x-6">
                    <nav class="hidden items-center gap-1 lg:flex" aria-label="{{ __('common.main_navigation') }}">
                        <flux:navbar.item class="data-current:after:-bottom-4!" :href="route('home')" :current="request()->routeIs('home', 'events.show')" wire:navigate>{{ __('common.calendar') }}</flux:navbar.item>
                        <flux:navbar.item class="data-current:after:-bottom-4!" :href="route('groups.index')" :current="request()->routeIs('groups.*')" wire:navigate>{{ __('common.groups') }}</flux:navbar.item>
                        <flux:navbar.item class="data-current:after:-bottom-4!" :href="route('locations.index')" :current="request()->routeIs('locations.*')" wire:navigate>{{ __('common.locations') }}</flux:navbar.item>
                        @if (config('calendar.newsletter.enabled'))
                            <flux:navbar.item class="data-current:after:-bottom-4!" :href="route('newsletter')" :current="request()->routeIs('newsletter*')" wire:navigate>{{ __('common.newsletter') }}</flux:navbar.item>
                        @endif
                    </nav>

                    <div class="hidden items-center gap-x-2 lg:flex">
                        @if ($legalLinks)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button icon="info" variant="ghost" :tooltip="__('common.info')" :aria-label="__('common.info')" />
                                <flux:navmenu class="w-64">
                                    @include('partials.info-menu')
                                </flux:navmenu>
                            </flux:dropdown>
                        @endif
                        @include('partials.locale-menu')
                        <flux:button :href="route('dashboard')" icon="settings" variant="ghost" :tooltip="__('common.admin')" :aria-label="__('common.admin')" />
                    </div>
                </div>
            </div>
        </flux:navbar>

        <main class="w-full p-6 lg:p-8">
            {{ $slot }}
        </main>


        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
