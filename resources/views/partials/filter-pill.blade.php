{{-- Ausgewählter Filter, Klick entfernt ihn; $key (Livewire-Eigenschaft), $slug, $name, $color --}}
<button type="button" wire:click="removeFilter(@js($key), @js($slug))" wire:key="active-{{ $key }}-{{ $slug }}"
        class="flex min-h-8 max-w-full cursor-pointer items-center gap-2 rounded-md bg-zinc-800/6 px-2.5 py-1 text-left text-sm font-medium text-zinc-800 transition-colors hover:bg-zinc-800/10 focus-visible:outline-2 focus-visible:outline-accent dark:bg-white/10 dark:text-white dark:hover:bg-white/15">
    @if ($color)
        <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $color }}"></span>
    @endif
    <span class="sr-only">{{ __('calendar.filter.remove') }}</span>
    <span class="min-w-0 [overflow-wrap:anywhere]">{{ $name }}</span>
    <flux:icon.x class="size-3.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
</button>
