<nav class="overflow-x-auto overflow-y-hidden border-b border-zinc-200 dark:border-zinc-700" aria-label="{{ __('common.sections') }}">
    <div class="flex gap-1 pb-2" x-data>
        @foreach ($tabs as $name => $label)
            <flux:navbar.item as="button" type="button" class="shrink-0 cursor-pointer data-current:after:-bottom-2!" wire:click="$set('tab', '{{ $name }}')" :current="$tab === $name"
                x-effect="$wire.tab === '{{ $name }}' && $el.scrollIntoView({ block: 'nearest' })"
                :badge="($counts[$name] ?? 0) ?: null">{{ $label }}</flux:navbar.item>
        @endforeach
    </div>
</nav>
