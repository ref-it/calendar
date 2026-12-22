<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Reihenfolge per Drag-and-drop (wire:sort="reorder") oder per Menü (move).
 */
trait ReordersRecords
{
    /**
     * Alle Datensätze in ihrer aktuellen Reihenfolge; sortiert wird die Spalte sort_order.
     *
     * @return Builder<covariant Model>
     */
    abstract protected function reorderQuery(): Builder;

    protected function reordered(): void {}

    public function reorder(int $id, int $position): void
    {
        $ids = $this->reorderQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $from = array_search($id, $ids, true);

        if ($from === false) {
            return;
        }

        array_splice($ids, $from, 1);
        array_splice($ids, max(0, min($position, count($ids))), 0, [$id]);

        DB::transaction(function () use ($ids) {
            foreach ($ids as $index => $id) {
                $this->reorderQuery()->getModel()->newQuery()->whereKey($id)->update(['sort_order' => $index]);
            }
        });

        $this->reordered();
    }

    public function move(int $id, int $offset): void
    {
        $index = $this->reorderQuery()->pluck('id')->map(fn ($id) => (int) $id)->search($id, true);

        if ($index !== false) {
            $this->reorder($id, $index + $offset);
        }
    }
}
