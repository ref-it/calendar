{{-- Sortierbare Tabellenspalte; Komponente mit App\Livewire\Concerns\SortsTable --}}
@props(['column', 'sortBy', 'direction'])

<flux:table.column sortable :sorted="$sortBy === $column" :direction="$direction" :wire:click="'sort(\''.$column.'\')'" {{ $attributes }}>
    {{ $slot }}
</flux:table.column>
