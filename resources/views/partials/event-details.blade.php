{{-- Termindetails; wird von der Kalenderansicht und der Einbettung genutzt (Daten aus Alpine: selected) --}}
@php
    // Links als Schaltflächen; <a> statt flux:button, weil href aus Alpine kommt
    $buttonClass = 'inline-flex h-8 items-center gap-2 rounded-md border border-zinc-200 bg-white px-3 text-sm font-medium text-zinc-800 shadow-xs hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-700 dark:text-white dark:hover:bg-zinc-600';
@endphp
<flux:modal name="event-details" class="w-full md:w-[36rem]" x-on:close="closeDetails()">
    <div class="flex flex-col gap-5" x-show="selected">
        <div class="space-y-2 pe-8">
            <div class="flex items-center gap-2 text-sm font-medium text-zinc-600 dark:text-zinc-300">
                <span class="size-3 rounded-full" :style="{ backgroundColor: detail.group.color }"></span>
                <flux:link x-bind:href="detail.group.page" x-bind:target="embedded ? '_blank' : null" x-text="detail.group.name"></flux:link>
            </div>
            <flux:heading size="xl" level="2" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span x-text="detail.title" :class="detail.cancelled ? 'line-through decoration-2' : ''"></span>
                <flux:badge x-show="detail.cancelled" color="red" size="sm">{{ __('common.cancelled') }}</flux:badge>
            </flux:heading>
        </div>

        <div x-show="detail.description" class="space-y-2">
            <div id="event-detail-description" :class="descriptionOpen ? '' : 'line-clamp-4'" class="whitespace-pre-line [overflow-wrap:anywhere] text-sm leading-6 text-zinc-700 dark:text-zinc-300"><template x-for="(part, index) in detail.description" :key="index"><span><template x-if="part.url"><a class="text-link" :href="part.url" target="_blank" rel="noopener noreferrer" x-text="part.text"></a></template><template x-if="!part.url"><span x-text="part.text"></span></template></span></template></div>
            <flux:button size="xs" x-show="descriptionLong" x-on:click="toggleDescription()" x-bind:aria-expanded="descriptionOpen" aria-controls="event-detail-description">
                <span x-text="descriptionOpen ? '{{ __('calendar.event.show_less') }}' : '{{ __('calendar.event.show_more') }}'"></span>
                <flux:icon.chevron-down variant="micro" class="size-3.5 transition-transform" x-bind:class="descriptionOpen ? 'rotate-180' : ''" />
            </flux:button>
        </div>

        <div class="flex items-start gap-3">
            <flux:icon.clock variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
            <span x-text="detail.when"></span>
        </div>

        <template x-if="detail.tags.length">
            <div class="flex items-start gap-3">
                <flux:icon.tags variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div class="flex min-w-0 flex-wrap gap-1">
                    <template x-for="tag in selected.tags" :key="tag.slug">
                        <flux:badge size="sm"><span x-text="tag.name"></span></flux:badge>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="detail.location || detail.locationRaw">
            <div class="flex items-start gap-3">
                <flux:icon.map-pin variant="mini" class="mt-0.5 shrink-0 text-zinc-400" />
                <div class="min-w-0 space-y-1">
                    <template x-if="selected.location">
                        <div>
                            <flux:link x-bind:href="selected.location.page" x-bind:target="embedded ? '_blank' : null" x-text="selected.location.name"></flux:link>
                            <div class="text-sm text-zinc-500 dark:text-zinc-400" x-show="selected.location.address" x-text="selected.location.address"></div>
                            <div class="mt-1 whitespace-pre-line text-sm text-zinc-600 dark:text-zinc-300" x-show="selected.location.description" x-text="selected.location.description"></div>
                            <div class="mt-3 flex flex-wrap gap-2" x-show="selected.location.mapUrl || selected.location.url">
                                <a class="{{ $buttonClass }}" x-show="selected.location.mapUrl" :href="selected.location.mapUrl" target="_blank" rel="noopener">
                                    <flux:icon.map variant="micro" />
                                    {{ __('calendar.event.open_map') }}
                                </a>
                                <a class="{{ $buttonClass }}" x-show="selected.location.url" :href="selected.location.url" target="_blank" rel="noopener">
                                    <flux:icon.globe variant="micro" />
                                    {{ __('calendar.event.location_website') }}
                                </a>
                            </div>
                        </div>
                    </template>
                    <template x-if="!selected.location">
                        <div x-text="selected.locationRaw"></div>
                    </template>
                </div>
            </div>
        </template>

        <div x-show="detailHasMap" class="relative h-48 overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
            <div id="event-detail-map" class="size-full"></div>
            <x-map-consent />
        </div>

        <div class="flex flex-wrap gap-2">
            <a :href="detail.page" :target="embedded ? '_blank' : null" class="{{ $buttonClass }}">
                <flux:icon.calendar-days variant="micro" />
                {{ __('calendar.event.open') }}
            </a>
            <a x-show="detail.link" :href="detail.link" target="_blank" rel="noopener" class="{{ $buttonClass }}">
                {{ __('calendar.event.more_information') }}
                <flux:icon.external-link variant="micro" />
            </a>
        </div>
    </div>
</flux:modal>
