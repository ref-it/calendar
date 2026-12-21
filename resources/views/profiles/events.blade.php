{{--
    Liste anstehender Termine, nach Tagen gruppiert; $events, $hide: 'group'
    oder 'location' (die Angabe, um deren Seite es geht, entfällt)
--}}
@if ($events->isEmpty())
    <flux:text>{{ __('Zurzeit sind keine Termine geplant.') }}</flux:text>
@else
    <div x-data="eventList({{ Js::encode($events->map(fn ($event) => \App\Support\FeedEvent::from($event))->values()) }})"
         class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        @foreach ($events->groupBy(fn ($event) => $event->starts_at->toDateString()) as $day => $dayEvents)
            <h3 class="flex justify-between border-b border-zinc-200 bg-zinc-50 px-4 py-2 text-sm font-semibold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 [&:not(:first-child)]:border-t">
                <span>{{ $dayEvents->first()->starts_at->isoFormat('dddd, D. MMMM') }}</span>
                <span>{{ $dayEvents->first()->starts_at->year }}</span>
            </h3>
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($dayEvents as $event)
                    <li class="flex gap-4 px-4 py-3">
                        <div class="w-20 shrink-0 text-sm text-zinc-700 dark:text-zinc-300">
                            {{ $event->all_day ? __('ganztägig') : $event->starts_at->format('H:i') }}
                        </div>
                        <span class="mt-1.5 size-2.5 shrink-0 rounded-full" style="background-color: {{ $event->group->color }}"></span>
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                                <span @class(['line-through decoration-1' => $event->isCancelled()])>
                                    <button type="button" x-on:click="show('{{ $event->id }}')" class="cursor-pointer text-left hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ $event->title }}</button>
                                </span>
                                @if ($event->isCancelled())
                                    <flux:badge color="red" size="sm">{{ __('Abgesagt') }}</flux:badge>
                                @endif
                            </div>
                            @php
                                // Icon => Einträge; die Beschriftung nur für Screenreader
                                $metaLabels = ['map-pin' => __('Wo'), 'users' => __('Wer'), 'tags' => __('Was')];
                                $meta = [];
                                if ($hide !== 'location' && ($event->location || $event->location_raw)) {
                                    $meta['map-pin'] = $event->location
                                        ? [[$event->location->name, $event->location->pageUrl()]]
                                        : [[$event->location_raw, null]];
                                }
                                if ($hide !== 'group') {
                                    $meta['users'] = [[$event->group->name, $event->group->pageUrl()]];
                                }
                                if ($event->tags->isNotEmpty()) {
                                    $meta['tags'] = $event->tags->map(fn ($tag) => [$tag->name, \App\Support\CalendarOptions::url(route('home'), ['tags' => [$tag->slug]])])->all();
                                }
                            @endphp
                            @if ($meta)
                                <div class="flex flex-wrap gap-x-4 gap-y-0.5 text-sm text-zinc-600 dark:text-zinc-300">
                                    @foreach ($meta as $icon => $values)
                                        <span class="inline-flex items-start gap-1.5">
                                            <flux:icon :name="$icon" class="mt-0.5 size-4 text-zinc-400 dark:text-zinc-500" />
                                            <span class="sr-only">{{ $metaLabels[$icon] }}:</span>
                                            <span>
                                                @foreach ($values as [$text, $href])
                                                    @if ($href)<a href="{{ $href }}" class="transition-colors hover:text-accent-content">{{ $text }}</a>@else{{ $text }}@endif{{ $loop->last ? '' : ', ' }}
                                                @endforeach
                                            </span>
                                        </span>
                                    @endforeach
                                </div>
                            @endif
                            @if ($event->description)
                                <p class="line-clamp-2 text-sm text-zinc-500 dark:text-zinc-400">{{ $event->description }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endforeach

        @include('partials.event-details')
    </div>
@endif
