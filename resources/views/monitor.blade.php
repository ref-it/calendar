<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @class(['monitor', 'dark' => $monitor->theme === 'dark', 'monitor-light' => $monitor->theme === 'light'])>
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta name="robots" content="noindex" />
        <title>{{ $monitor->name }} – {{ config('app.name') }}</title>
        @include('partials.favicon')
        @vite(['resources/css/app.css', 'resources/js/monitor.js'])
        @livewireStyles
    </head>
    <body>
        <div x-data="monitorDisplay({{ Js::encode($config) }})" x-bind:style="mainStyle" class="relative h-screen w-screen overflow-hidden">
            <template x-for="slide in visible" :key="slide.key">
                <div class="monitor-slide absolute inset-x-0 top-0" :class="showBanner || !fullscreen ? 'bottom-[10.5vh]' : 'bottom-0'">
                    <template x-if="slide.type === 'event'">
                        <section class="flex h-full items-center gap-[6vh] p-[4vh] pt-[8vh]">
                            <div class="absolute inset-x-[4vh] top-[4vh] flex gap-[1vh]">
                                <template x-for="segment in slide.content.segments" :key="segment.number">
                                    <div class="monitor-segment">
                                        <div class="h-full bg-(--monitor-main)" :class="segment.active ? 'monitor-progress' : (segment.done ? 'w-full' : 'w-0')" x-bind:style="segment.active && progressStyle"></div>
                                    </div>
                                </template>
                            </div>
                            <div class="monitor-enter-left flex w-[28vh] shrink-0 flex-col items-center gap-[5vh]">
                                <template x-if="slide.content.icon">
                                    <i class="monitor-event-icon fa-solid" :class="'fa-' + slide.content.icon" aria-hidden="true"></i>
                                </template>
                                <template x-if="!slide.content.icon && slide.content.logo">
                                    <img :src="slide.content.logo" alt="" class="size-[21vh] object-contain" />
                                </template>
                                <template x-if="!slide.content.icon && !slide.content.logo">
                                    <i class="monitor-event-icon fa-solid fa-calendar" aria-hidden="true"></i>
                                </template>
                                <template x-if="slide.content.qr">
                                    <img :src="slide.content.qr" alt="" class="size-[23vh]" />
                                </template>
                            </div>
                            <div class="monitor-enter-right flex min-w-0 flex-1 flex-col justify-center gap-[2.5vh] self-stretch overflow-hidden">
                                <p class="monitor-kicker text-(--monitor-muted)" x-text="slide.content.dayLabel + ' · ' + slide.content.time"></p>
                                <h1 class="monitor-event-name line-clamp-2 hyphens-auto [overflow-wrap:anywhere]" :class="slide.content.cancelled && 'monitor-cancelled'" x-text="slide.content.title"></h1>
                                <p x-show="slide.content.cancelled" class="text-[4.5vh] font-bold text-[tomato]">{{ __('monitor.cancelled') }}</p>
                                <div class="flex flex-col gap-[1.4vh] text-[4.7vh] text-(--monitor-muted)">
                                    <p class="flex items-center gap-[1.5vh]">
                                        <flux:icon name="users" class="size-[4.4vh] shrink-0" /><span class="line-clamp-1 min-w-0" x-text="slide.content.group"></span>
                                    </p>
                                    <p x-show="slide.content.location" class="flex items-center gap-[1.5vh]">
                                        <flux:icon name="map-pin" class="size-[4.4vh] shrink-0" /><span class="line-clamp-1 min-w-0" x-text="slide.content.location"></span>
                                    </p>
                                </div>
                            </div>
                        </section>
                    </template>

                    <template x-if="slide.content.timer !== undefined">
                        <section class="flex h-full items-center gap-[6vh] p-[4vh] pt-[8vh]">
                            <div x-show="slide.content.timer" class="absolute inset-x-[4vh] top-[4vh] flex">
                                <div class="monitor-segment">
                                    <div class="h-full bg-(--monitor-main)" x-bind:style="timedStyle"></div>
                                </div>
                            </div>
                            <div class="monitor-enter-left flex w-[28vh] shrink-0 flex-col items-center gap-[5vh]">
                                <i class="monitor-event-icon fa-solid" :class="'fa-' + slide.content.icon" aria-hidden="true"></i>
                            </div>
                            <div class="monitor-enter-right flex min-w-0 flex-1 flex-col justify-center gap-[2.5vh] self-stretch overflow-hidden">
                                <p class="monitor-kicker truncate text-(--monitor-muted)" x-text="slide.content.kicker"></p>
                                <h1 class="monitor-event-name line-clamp-2 hyphens-auto [overflow-wrap:anywhere]" x-text="slide.content.title"></h1>
                                <p x-show="slide.content.highlight" class="line-clamp-1 text-[9vh] leading-[1.2] font-bold" x-text="slide.content.highlight"></p>
                                <p x-show="slide.content.info" class="line-clamp-2 text-[4.7vh] leading-[1.3]" x-text="slide.content.info"></p>
                            </div>
                            <div class="monitor-enter-right flex shrink-0 gap-[1.5vh] self-start">
                                <template x-for="part in countdown" :key="part.label">
                                    <div class="monitor-card monitor-countdown">
                                        <span class="monitor-countdown-value" x-text="part.value"></span>
                                        <span class="text-[2.4vh] text-(--monitor-muted)" x-text="part.label"></span>
                                    </div>
                                </template>
                            </div>
                        </section>
                    </template>

                    <template x-if="slide.type === 'weather'">
                        <section class="h-full p-[4vh] flex flex-col">
                            <h1 class="monitor-title" x-text="t('weather_in', { station: slide.content.station })"></h1>
                            <div class="monitor-hours" x-bind:style="slide.content.gridStyle">
                                <template x-for="day in slide.content.days" :key="day.key">
                                    <div class="monitor-card row-start-1 py-[2vh]" x-bind:style="day.style">
                                        <div class="monitor-card-date truncate" x-text="day.label"></div>
                                    </div>
                                </template>
                                <template x-for="hour in slide.content.hours" :key="hour.time">
                                    <div class="monitor-card row-start-2">
                                        <div class="monitor-card-date" x-text="hour.time"></div>
                                        <img :src="hour.icon" :alt="hour.description" class="w-[18vh] max-w-full" />
                                        <div class="monitor-temperature"><span x-bind:style="hour.temperature.style" x-text="hour.temperature.value"></span><span class="monitor-unit">°C</span></div>
                                    </div>
                                </template>
                                <div class="col-[-2/-1] row-[1/3] flex min-w-0 flex-col gap-[2vh]">
                                    <div class="monitor-card flex-1">
                                        <flux:icon name="sunrise" class="size-[8vh] text-yellow-400" />
                                        <div class="text-[5vh]" x-text="slide.content.sunrise"></div>
                                    </div>
                                    <div class="monitor-card flex-1">
                                        <flux:icon name="sunset" class="size-[8vh] text-yellow-400" />
                                        <div class="text-[5vh]" x-text="slide.content.sunset"></div>
                                    </div>
                                </div>
                            </div>
                            <p class="monitor-source flex justify-between gap-[4vh]"><span>{{ __('monitor.no_guarantee') }}</span><span>{{ __('monitor.source_dwd') }}</span></p>
                        </section>
                    </template>

                    <template x-if="slide.type === 'forecast'">
                        <section class="h-full p-[4vh] flex flex-col">
                            <h1 class="monitor-title" x-text="t('weather_in', { station: slide.content.station })"></h1>
                            <div class="monitor-columns">
                                <template x-for="day in slide.content.days" :key="day.key">
                                    <div class="monitor-card">
                                        <div class="monitor-card-date" x-text="day.label"></div>
                                        <img :src="day.icon" :alt="day.description" class="w-[14vh] max-w-full" />
                                        <div class="monitor-temperature text-[5.5vh]">
                                            <div><span x-bind:style="day.max.style" x-text="day.max.value"></span><span class="monitor-unit">°C</span></div>
                                            <div><span x-bind:style="day.min.style" x-text="day.min.value"></span><span class="monitor-unit">°C</span></div>
                                        </div>
                                        <div class="flex flex-col gap-[1vh]">
                                            <div x-show="day.sunshine" class="monitor-metric"><flux:icon name="sun" class="size-[4vh] shrink-0 text-yellow-400" /><span><span x-text="day.sunshine"></span><span class="monitor-unit">h</span></span></div>
                                            <div x-show="day.precipitation" class="monitor-metric"><flux:icon name="droplets" class="size-[4vh] shrink-0 text-sky-400" /><span><span x-text="day.precipitation"></span><span class="monitor-unit">mm</span></span></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <p class="monitor-source flex justify-between gap-[4vh]"><span>{{ __('monitor.no_guarantee') }}</span><span>{{ __('monitor.source_dwd') }}</span></p>
                        </section>
                    </template>

                    <template x-if="slide.type === 'canteen'">
                        <section class="flex h-full flex-col p-[4vh]">
                            <p class="monitor-overline flex justify-between gap-[4vh]"><span x-text="slide.content.kicker"></span><span x-show="slide.content.counter" x-text="slide.content.counter"></span></p>
                            <h1 class="monitor-title" x-text="slide.content.name"></h1>
                            <div class="mb-[3vh] flex min-h-0 flex-1 flex-col gap-[1.2vh]">
                                <div x-show="slide.content.prices" class="monitor-meal-row text-[3vh] text-(--monitor-muted)">
                                    <span class="w-[5vh] shrink-0"></span>
                                    <span class="flex-1"></span>
                                    @foreach (['students', 'staff', 'guests'] as $label)
                                        <span class="monitor-meal-price">{{ __('monitor.'.$label) }}</span>
                                    @endforeach
                                </div>
                                <template x-for="meal in slide.content.meals" :key="meal.name">
                                    <div class="monitor-meal-row monitor-meal-card">
                                        <span class="flex w-[5vh] shrink-0 justify-center">
                                            <template x-if="meal.vegan || meal.vegetarian">
                                                <flux:icon name="leaf" class="size-[4.5vh]" x-bind:class="meal.vegan ? 'text-(--monitor-vegan)' : 'text-(--monitor-vegetarian)'" />
                                            </template>
                                        </span>
                                        <span class="line-clamp-2 min-w-0 flex-1 text-[3.8vh] leading-[1.25] font-bold" x-text="meal.name"></span>
                                        <template x-for="price in slide.content.prices ? meal.prices : []" :key="price.label">
                                            <span class="monitor-meal-price" :class="price.primary ? 'text-[4.6vh] font-bold' : 'text-[3.8vh] text-(--monitor-muted)'" x-text="price.value"></span>
                                        </template>
                                    </div>
                                </template>
                            </div>
                            <div class="monitor-source flex justify-between gap-[4vh]">
                                <span x-show="slide.content.legend" class="flex gap-[3vh] font-bold">
                                    <span class="flex items-center gap-[0.8vh] text-(--monitor-vegan)"><flux:icon name="leaf" class="size-[3.2vh]" />{{ __('monitor.vegan') }}</span>
                                    <span class="flex items-center gap-[0.8vh] text-(--monitor-vegetarian)"><flux:icon name="leaf" class="size-[3.2vh]" />{{ __('monitor.vegetarian') }}</span>
                                </span>
                                <span class="ms-auto">{{ __('monitor.no_guarantee') }} · {{ __('monitor.source_canteen') }}</span>
                            </div>
                        </section>
                    </template>

                    <template x-if="slide.type === 'menu'">
                        <section class="flex h-full flex-col p-[4vh]">
                            <h1 class="monitor-title flex items-center gap-[3vh] overflow-visible!">
                                <i class="fa-solid shrink-0 text-(--monitor-title)" :class="'fa-' + slide.content.icon" aria-hidden="true"></i>
                                <span class="min-w-0 truncate" x-text="slide.content.name"></span>
                                <span x-show="slide.content.counter" class="ms-auto text-[3.4vh] text-(--monitor-muted)" x-text="slide.content.counter"></span>
                            </h1>
                            <div class="flex min-h-0 flex-1 flex-col gap-[1.2vh]">
                                <template x-for="(product, index) in slide.content.products" :key="index">
                                    <div class="monitor-meal-row monitor-meal-card monitor-menu-card" :class="product.special && 'monitor-menu-special'">
                                        <span class="flex w-[6vh] shrink-0 justify-center">
                                            <template x-if="product.special">
                                                <i class="fa-solid fa-star text-[5vh] text-(--monitor-title)" aria-hidden="true"></i>
                                            </template>
                                        </span>
                                        <span class="line-clamp-1 min-w-0 flex-1 text-[6vh] leading-[1.25] font-bold" x-text="product.name"></span>
                                        <div class="flex shrink-0 flex-col">
                                            <template x-for="(option, i) in product.options" :key="i">
                                                <div class="flex items-baseline gap-[3vh] leading-[1.25]">
                                                    <span class="w-[18vh] text-right text-[6vh] text-(--monitor-muted)" x-text="option.size"></span>
                                                    <span class="monitor-meal-price w-[24vh] text-[6vh] font-bold" x-text="option.price"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </section>
                    </template>

                    <template x-if="slide.type === 'image'">
                        <div class="h-full" x-bind:style="'background-color: ' + slide.content.background">
                            <img :src="slide.content.url" alt="" class="size-full object-contain" />
                        </div>
                    </template>

                    <template x-if="slide.type === 'video'">
                        <div class="h-full" x-bind:style="'background-color: ' + slide.content.background">
                            <video :src="slide.content.url" muted playsinline preload="auto" class="size-full object-contain" x-on:ended="videoEnded()"></video>
                        </div>
                    </template>

                    <template x-if="slide.type === 'warning'">
                        <section class="flex h-full flex-col gap-[3vh] p-[6vh] text-white" :class="slide.content.severe ? 'bg-red-700' : 'bg-amber-700'">
                            <p class="monitor-kicker flex items-center gap-[2vh]">
                                <flux:icon name="triangle-exclamation-point" class="size-[6vh] shrink-0" />
                                <span x-text="slide.content.label + (slide.content.kicker ? ' · ' + slide.content.kicker : '')"></span>
                            </p>
                            <h1 class="line-clamp-2 text-[10.5vh] leading-[1.2] font-bold hyphens-auto [overflow-wrap:anywhere]" x-text="slide.content.title"></h1>
                            <p class="line-clamp-6 text-[4.4vh] leading-[1.4] whitespace-pre-line hyphens-auto" x-text="slide.content.description"></p>
                            <div class="monitor-warning-footer">
                                <span>{{ __('monitor.source_nina') }}</span>
                                <span class="text-[6vh] leading-none" x-text="clock"></span>
                            </div>
                        </section>
                    </template>

                    <template x-if="slide.type === 'warnings'">
                        <section class="flex h-full flex-col gap-[4vh] p-[6vh]">
                            <h1 class="text-[9vh] leading-[1.25] font-bold" x-text="slide.content.heading"></h1>
                            <div class="flex min-h-0 flex-col gap-[3.5vh]">
                                <template x-for="(item, index) in slide.content.items" :key="index">
                                    <div class="flex items-center gap-[4vh]">
                                        <div class="flex size-[13vh] shrink-0 items-center justify-center rounded-[1.5vh] text-white" :class="item.severe ? 'bg-red-700' : 'bg-amber-700'">
                                            <flux:icon name="triangle-exclamation-point" class="size-[7.5vh]" />
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="truncate text-[6vh] leading-[1.25] font-bold" x-text="item.title"></div>
                                            <div class="truncate text-[3.6vh] text-(--monitor-muted)" x-text="item.description"></div>
                                        </div>
                                        <template x-if="item.until">
                                            <div class="shrink-0 text-right text-[3.8vh] text-(--monitor-muted)">
                                                <div x-text="t('until', { time: item.until.day })"></div>
                                                <div x-text="item.until.time"></div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <p x-show="slide.content.more" class="text-[4vh] text-(--monitor-muted)" x-text="t('more', { count: slide.content.more })"></p>
                            </div>
                            <div class="monitor-warning-footer text-(--monitor-muted)">
                                <span>{{ __('monitor.source_nina') }}</span>
                                <span class="text-[6vh] leading-none" x-text="clock"></span>
                            </div>
                        </section>
                    </template>
                </div>
            </template>

            <div x-show="idle || !data" class="flex h-full flex-col items-center justify-center p-[5vh] text-center text-[6vh]">
                <div class="text-[10vh] text-(--monitor-title)" x-text="name"></div>
                <flux:icon name="monitor" class="my-[5vh] size-[15vh]" />
                <div x-show="!data && !failed">{{ __('monitor.loading') }}</div>
                <div x-show="failed" x-cloak class="text-[tomato]">{{ __('monitor.failed') }}</div>
            </div>

            <div x-show="showBanner" x-cloak class="absolute inset-x-0 bottom-0 z-10 flex h-[10.5vh] items-center gap-[2vh] px-[4vh] text-[5vh] font-bold text-white" :class="banner && banner.severe ? 'bg-red-700' : 'bg-amber-700'">
                <flux:icon name="triangle-exclamation-point" class="size-[6vh] shrink-0" />
                <span class="truncate pe-[22vh]" x-text="banner && banner.title"></span>
            </div>

            <div x-show="!fullscreen" class="monitor-clock" :class="showBanner && 'monitor-clock-banner'" x-text="clock"></div>
        </div>

        @livewireScripts
    </body>
</html>
