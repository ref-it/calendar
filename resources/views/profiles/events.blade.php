{{--
    Liste anstehender Termine; $events, $hide: 'group' oder 'location'
    (die Angabe, um deren Seite es geht, entfällt)
--}}
<ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
    @foreach ($events as $event)
        <li>
            <a href="{{ $event->pageUrl() }}" wire:navigate class="group flex items-center gap-4 p-3 transition-colors hover:bg-zinc-800/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:hover:bg-white/10">
                @include('partials.event-date')
                <div class="min-w-0 [overflow-wrap:anywhere] hyphens-auto" lang="{{ \App\Support\Locale::DEFAULT }}">
                    <div class="flex flex-wrap items-center gap-x-2 font-semibold text-zinc-900 dark:text-white">
                        <span class="text-link font-semibold"><span @class(['line-through' => $event->isCancelled()])>{{ $event->title }}</span></span>
                        @if ($event->isCancelled())
                            <flux:badge color="red" size="sm">{{ __('common.cancelled') }}</flux:badge>
                        @endif
                    </div>
                    <div class="text-sm text-zinc-600 dark:text-zinc-300">
                        {{ collect([
                            $event->timeLabel(),
                            $hide === 'location' ? null : ($event->location->name ?? $event->location_raw),
                            $hide === 'group' ? null : $event->group->name,
                        ])->filter()->implode(', ') }}
                    </div>
                    @if ($event->tags->isNotEmpty())
                        <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ $event->tags->pluck('name')->implode(', ') }}</div>
                    @endif
                </div>
            </a>
        </li>
    @endforeach
</ul>
