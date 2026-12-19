<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Livewire\Attributes\Url;

/**
 * Sortierbare Tabellen (flux:table.column sortable, siehe <x-sort-column>).
 * Spalte und Richtung stehen in der URL; ohne Auswahl gilt die Standardsortierung.
 */
trait SortsTable
{
    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: 'asc')]
    public string $sortDirection = 'asc';

    /**
     * Sortierbare Spalten: Name => Datenbankspalte oder fn (Builder $query, string $direction).
     *
     * @return array<string, string|Closure>
     */
    abstract protected function sortable(): array;

    public function sort(string $column): void
    {
        if (! array_key_exists($column, $this->sortable())) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /**
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @param  Closure(TQuery): mixed  $default  Standardsortierung
     * @return TQuery
     */
    protected function applySort(Builder $query, Closure $default): Builder
    {
        $sort = $this->sortable()[$this->sortBy] ?? null;
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        match (true) {
            $sort === null => $default($query),
            is_string($sort) => $query->orderBy($sort, $direction),
            default => $sort($query, $direction),
        };

        return $query;
    }
}
