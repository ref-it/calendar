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
        @include('partials.calendar-texts')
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
            ]) }})" class="space-y-4">

            @if ($config['filter'] && ($groups->count() > 1 || $tags->isNotEmpty()))
                @php($pill = 'flex max-w-full items-center gap-2 rounded-md bg-zinc-800/6 px-2 py-1 text-left text-sm leading-5 font-medium text-zinc-800 transition-colors hover:bg-zinc-800/10 focus-visible:outline-2 focus-visible:outline-accent data-checked:bg-accent data-checked:text-accent-foreground dark:bg-white/10 dark:text-white/70 dark:hover:bg-white/15 dark:hover:text-white dark:data-checked:bg-accent dark:data-checked:text-accent-foreground')
                <div class="space-y-2 p-0.5">
                    @if ($groups->count() > 1)
                        <div role="group" aria-label="{{ __('common.groups') }}" class="flex gap-2.5">
                            <flux:icon.users class="mt-1.5 size-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                            <div class="flex min-w-0 flex-wrap gap-2">
                                @foreach ($groups as $group)
                                    <button type="button" x-on:click="toggle('groups', @js($group->slug))" class="group {{ $pill }}"
                                        :data-checked="isActive('groups', @js($group->slug))" :aria-pressed="isActive('groups', @js($group->slug))">
                                        <span class="size-2.5 shrink-0 rounded-full ring-current group-data-checked:ring-2" style="background-color: {{ $group->color }}"></span>
                                        <span class="min-w-0 [overflow-wrap:anywhere]">{{ $group->name }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($tags->isNotEmpty())
                        <div role="group" aria-label="{{ __('common.tags') }}" class="flex gap-2.5">
                            <flux:icon.tags class="mt-1.5 size-4 shrink-0 text-zinc-400 dark:text-zinc-500" />
                            <div class="flex min-w-0 flex-wrap gap-2">
                                @foreach ($tags as $tag)
                                    <button type="button" x-on:click="toggle('tags', @js($tag->slug))" class="{{ $pill }} [overflow-wrap:anywhere]"
                                        :data-checked="isActive('tags', @js($tag->slug))" :aria-pressed="isActive('tags', @js($tag->slug))">
                                        {{ $tag->name }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div x-ref="calendar"></div>

            <div x-show="canLoadMore" x-cloak class="flex justify-center">
                <flux:button size="sm" icon="chevron-down" loading x-on:click="loadMore()" x-bind:disabled="loading" x-bind:data-flux-loading="loading">{{ __('calendar.load_more') }}</flux:button>
            </div>

            <p x-show="failed" x-cloak class="text-sm text-red-600">{{ __('calendar.failed') }}</p>

            @include('partials.event-details')
        </div>

        @livewireScripts
        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
