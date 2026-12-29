{{-- Wochenansicht auf schmalen Bildschirmen: Termine des gewählten Tages (mobile-bar) und die nächsten --}}
<div x-show="agenda" x-cloak class="space-y-5">
    <div class="space-y-2">
        <template x-for="event in dayEvents" :key="event.id">
            <button type="button" x-on:click="openById(event.id)" :style="{ '--event-color': event.color }"
                    class="event-tint block w-full cursor-pointer rounded-lg px-3.5 py-3 text-left focus-visible:outline-2 focus-visible:outline-accent">
                <span class="event-ink flex items-center gap-2 text-sm font-medium tabular-nums">
                    <span class="size-2 shrink-0 rounded-full bg-(--event-color)"></span>
                    <span x-text="event.time"></span>
                    <span x-show="event.cancelled">{{ __('common.cancelled') }}</span>
                </span>
                <span class="block font-semibold text-zinc-900 [overflow-wrap:anywhere] hyphens-auto dark:text-white" lang="{{ \App\Support\Locale::DEFAULT }}" :class="event.cancelled ? 'line-through decoration-1' : ''" x-text="event.title"></span>
                <span class="block text-sm text-zinc-600 dark:text-zinc-300" x-text="event.meta"></span>
            </button>
        </template>
        <p x-show="dayEvents.length === 0 && !loading" class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('calendar.no_events') }}</p>
    </div>

    <div x-show="nextEvents.length" class="space-y-2">
        <h3 class="font-semibold text-zinc-900 dark:text-white">{{ __('common.next_events') }}</h3>
        <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
            <template x-for="event in nextEvents" :key="event.id">
                <button type="button" x-on:click="openById(event.id)" class="flex w-full cursor-pointer gap-3 px-3.5 py-3 text-left transition-colors hover:bg-zinc-800/5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:hover:bg-white/10">
                    <span class="mt-2 size-2 shrink-0 rounded-full" :style="{ backgroundColor: event.color }"></span>
                    <span class="min-w-0">
                        <span class="block font-medium text-zinc-900 [overflow-wrap:anywhere] hyphens-auto dark:text-white" lang="{{ \App\Support\Locale::DEFAULT }}" :class="event.cancelled ? 'line-through decoration-1' : ''" x-text="event.title"></span>
                        <span class="block text-sm text-zinc-600 dark:text-zinc-300" x-text="event.when"></span>
                    </span>
                </button>
            </template>
        </div>
    </div>
</div>
