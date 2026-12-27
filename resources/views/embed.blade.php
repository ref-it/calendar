<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => $config['theme'] === 'dark'])>
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="map-style" content="{{ config('calendar.map_style') }}" />
        <meta name="robots" content="noindex" />
        <title>{{ config('app.name') }}</title>
        @if ($config['theme'] === 'auto')
            <script nonce="{{ Vite::cspNonce() }}">
                if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            </script>
        @endif
        @vite(['resources/css/app.css', 'resources/js/calendar.js'])
        @livewireStyles
    </head>
    {{-- Eigener Hintergrund passend zum Farbschema: auf einer hellen Seite bliebe
         heller Text sonst unlesbar (und umgekehrt) --}}
    <body class="calendar-embed bg-white text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-100">
        <div x-data="calendarView({{ Js::encode([
                'feedUrl' => route('events.feed'),
                'view' => $config['view'],
                'homeUrl' => route('home'),
                'upcomingDays' => \App\Support\CalendarOptions::upcomingDays(),
                'header' => $config['header'],
                'groups' => $config['groups'],
                'locations' => $config['locations'],
                'tags' => $config['tags'],
                'embed' => true,
            ]) }})" class="space-y-3">

            @if ($config['filter'] && ($groups->count() > 1 || $tags->isNotEmpty()))
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    @if ($groups->count() > 1)
                        @foreach ($groups as $group)
                            <button type="button" x-on:click="toggle('groups', @js($group->slug))"
                                class="inline-flex max-w-full items-center gap-2 rounded-md border px-3 py-1 text-left transition"
                                :class="filters.groups.length === 0 || isActive('groups', @js($group->slug))
                                    ? 'border-accent bg-accent text-accent-foreground'
                                    : 'border-zinc-200 bg-white hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700'">
                                <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                                <span class="min-w-0 [overflow-wrap:anywhere]">{{ $group->name }}</span>
                            </button>
                        @endforeach
                    @endif

                    @foreach ($tags as $tag)
                        <button type="button" x-on:click="toggle('tags', @js($tag->slug))"
                            class="max-w-full rounded-md border px-3 py-1 text-left transition [overflow-wrap:anywhere]"
                            :class="isActive('tags', @js($tag->slug))
                                ? 'border-accent bg-accent text-accent-foreground'
                                : 'border-zinc-200 bg-white hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700'">
                            #{{ $tag->name }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div x-ref="calendar"></div>

            <div x-show="canLoadMore" x-cloak class="flex justify-center">
                <flux:button size="sm" icon="chevron-down" loading x-on:click="loadMore()" x-bind:disabled="loading" x-bind:data-flux-loading="loading">{{ __('Weitere Termine') }}</flux:button>
            </div>

            <p x-show="failed" x-cloak class="text-sm text-red-600">{{ __('Termine konnten nicht geladen werden.') }}</p>

            @include('partials.event-details')
        </div>

        @livewireScripts
        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
