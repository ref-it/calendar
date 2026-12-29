{{-- Kopf der Kalenderseite auf schmalen Bildschirmen, ersetzt dort die Navigationsleiste: Menü, Zeitraum, Ansicht, Filter und Tage der Woche --}}
<header wire:ignore class="sticky top-0 z-10 -mx-6 -mt-6 border-b border-zinc-200 bg-zinc-100 px-3 md:hidden dark:border-zinc-700 dark:bg-zinc-800">
    <div class="flex h-14 items-center">
        <flux:sidebar.toggle icon="menu" :aria-label="__('common.menu')" />

        <div class="flex min-w-0 grow flex-wrap items-baseline gap-x-2 px-2 leading-tight font-semibold max-[359px]:gap-x-1.5 max-[359px]:text-sm text-zinc-900 dark:text-white">
            <span x-text="agenda ? mobileTitle : '{{ __('common.calendar') }}'"></span>
            <span x-show="agenda" x-text="weekNumber" class="text-sm font-normal whitespace-nowrap max-[359px]:text-xs text-zinc-600 dark:text-zinc-300"></span>
        </div>

        <flux:dropdown align="end">
            <flux:button variant="ghost" icon="calendar-days" :aria-label="__('calendar.view')" />
            <flux:menu>
                <flux:menu.radio.group x-model="tab">
                    <flux:menu.radio value="dayGridMonth">{{ __('calendar.month') }}</flux:menu.radio>
                    <flux:menu.radio value="dayGridWeek">{{ __('calendar.week') }}</flux:menu.radio>
                    <flux:menu.radio value="listMonth">{{ __('calendar.list') }}</flux:menu.radio>
                    <flux:menu.radio value="map">{{ __('common.map') }}</flux:menu.radio>
                </flux:menu.radio.group>
            </flux:menu>
        </flux:dropdown>

        <div class="relative">
            <flux:button variant="ghost" icon="funnel" x-on:click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen" aria-controls="calendar-filters" :aria-label="__('calendar.filter.toggle')" />
            <span x-show="filterCount" x-cloak x-text="filterCount" class="pointer-events-none absolute end-0 top-0 min-w-4 rounded-md bg-accent px-1 text-center text-[0.6875rem] leading-4 font-medium text-accent-foreground tabular-nums"></span>
        </div>
    </div>

    <div x-show="agenda" x-on:touchstart.passive="swipeStart($event)" x-on:touchend.passive="swipeEnd($event)" role="group" aria-label="{{ __('calendar.select_day') }}" class="grid grid-cols-7 gap-1 pb-2.5">
        <template x-for="item in weekDays" :key="item.key">
            <button type="button" x-on:click="day = item.key" :aria-pressed="item.key === day" :aria-label="item.label"
                    class="flex cursor-pointer flex-col items-center gap-0.5 rounded-lg pt-1.5 pb-2 text-zinc-800 transition-colors hover:bg-zinc-800/5 focus-visible:outline-2 focus-visible:outline-accent aria-pressed:bg-accent aria-pressed:text-accent-foreground dark:text-white dark:hover:bg-white/10 dark:aria-pressed:bg-accent dark:aria-pressed:text-accent-foreground">
                <span class="text-xs" x-text="item.weekday"></span>
                <span class="font-semibold tabular-nums" :class="item.today && item.key !== day ? 'text-accent-content' : ''" x-text="item.number"></span>
                <span class="flex h-1.5 gap-0.5">
                    <template x-for="dot in item.dots" :key="dot">
                        <span class="size-1.5 rounded-full bg-current opacity-50"></span>
                    </template>
                </span>
            </button>
        </template>
    </div>
</header>
