{{-- Mehrfachauswahl der Kalenderansicht; $key (Livewire-Eigenschaft), $label, $search, $options (Gruppen, Orte oder Tags);
    $all (optional): Darstellung als Formularfeld, Text ohne Auswahl --}}
@php($all ??= null)
<flux:dropdown :align="$all ? 'start' : 'end'" wire:key="filter-{{ $key }}">
    @php($count = count($this->{$key}))
    @if ($all)
        <flux:button icon:trailing="chevron-down" class="w-full justify-between! px-3! font-normal!" :aria-label="$label.': '.($count ? __('calendar.filter.selected', ['count' => $count]) : $all)">
            {{ $count ? __('calendar.filter.selected', ['count' => $count]) : $all }}
        </flux:button>
    @else
        <flux:button icon:trailing="chevron-down" :class="'w-full max-sm:px-2!'.($count ? ' max-sm:[&_[data-flux-icon]]:hidden' : '')">
            {{ $label }}
            @if ($count)
                <span class="rounded-md bg-accent px-1.5 text-xs leading-5 font-medium text-accent-foreground tabular-nums">{{ $count }}</span>
            @endif
        </flux:button>
    @endif

    <div popover="manual" x-data="filterList(@js($key), {{ Js::encode($options->map->only('name', 'slug')->values()) }})"
         @class([$all ? 'w-96' : 'w-72', 'max-w-[calc(100vw-2rem)] rounded-lg border border-zinc-200 bg-white p-2 shadow-lg dark:border-zinc-600 dark:bg-zinc-700'])>
        @if ($options->count() >= $this::FILTER_SEARCH_FROM)
            <label for="filter-{{ $key }}" class="sr-only">{{ $search }}</label>
            <flux:input id="filter-{{ $key }}" x-model="term" size="sm" icon="search" :placeholder="$search.' …'" class="mb-2" />
        @endif
        <flux:checkbox.group wire:model.live="{{ $key }}" :aria-label="$label" class="max-h-72 overflow-y-auto">
            @foreach ($options as $option)
                <label x-show="visible(@js($option->name), @js($option->slug))" wire:key="{{ $key }}-{{ $option->id }}"
                       class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm font-medium text-zinc-800 hover:bg-zinc-800/5 dark:text-white dark:hover:bg-white/10">
                    <flux:checkbox :value="$option->slug" />
                    @if ($option instanceof \App\Models\Group)
                        <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $option->color }}"></span>
                    @endif
                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ $option->name }}</span>
                </label>
            @endforeach
        </flux:checkbox.group>
        <flux:text x-show="empty" x-cloak size="sm" class="px-2 py-2">{{ __('common.no_results') }}</flux:text>
    </div>
</flux:dropdown>
