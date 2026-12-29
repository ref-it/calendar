<?php

namespace App\Livewire\Concerns;

use App\Models\Group;

/**
 * Auswahl von Gruppen, Orten und Tags (siehe partials/filter-dropdown und partials/filter-pill).
 * Die Komponente stellt groups, locations und tags sowie groupOptions, locationOptions und tagOptions bereit.
 */
trait SelectsFilters
{
    /** Ab so vielen Einträgen erhält eine Filterliste ein Suchfeld. */
    public const FILTER_SEARCH_FROM = 8;

    /**
     * Ausgewählte Einträge als [Eigenschaft, Slug, Name, Farbe].
     *
     * @return list<array{string, string, string, string|null}>
     */
    public function activeFilters(): array
    {
        $active = [];

        foreach (['groups' => $this->groupOptions, 'locations' => $this->locationOptions, 'tags' => $this->tagOptions] as $key => $options) {
            foreach ($options->whereIn('slug', $this->{$key}) as $option) {
                $active[] = [$key, $option->slug, $option->name, $option instanceof Group ? $option->color : null];
            }
        }

        return $active;
    }

    public function removeFilter(string $key, string $slug): void
    {
        if (in_array($key, ['groups', 'locations', 'tags'], true)) {
            $this->{$key} = array_values(array_diff($this->{$key}, [$slug]));
        }
    }
}
