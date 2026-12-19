<?php

use App\Livewire\Concerns\EditsProfile;
use App\Livewire\Concerns\SortsTable;
use App\Models\Event;
use App\Models\Location;
use App\Services\Geocoder;
use App\Services\LocationMatcher;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Orte')] class extends Component {
    use EditsProfile;
    use SortsTable;

    #[Url]
    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';
    public string $slug = '';
    public string $aliases = '';
    public string $address = '';
    public string $description = '';
    public string $url = '';
    public ?float $latitude = null;
    public ?float $longitude = null;

    /** Ortsangabe, die einem bestehenden Ort als Alias zugeordnet werden soll */
    public string $assignRaw = '';
    public ?int $assignLocationId = null;

    /**
     * @return Collection<int, Location>
     */
    #[Computed]
    public function locations(): Collection
    {
        $query = Location::query()
            ->withCount(['events', 'events as upcoming_count' => fn ($q) => $q->upcoming()])
            ->when($this->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$s}%")
                ->orWhereLike('address', "%{$s}%")
                ->orWhereLike('aliases', "%{$s}%")));

        return $this->applySort($query, fn ($q) => $q->orderBy('name'))->orderBy('name')->get();
    }

    protected function sortable(): array
    {
        return [
            'name' => 'name',
            // erst Orte mit Koordinaten (aufsteigend), dann ohne
            'map' => fn ($q, string $dir) => $q->orderByRaw('case when latitude is null then 1 else 0 end '.$dir),
            'events' => 'upcoming_count',
        ];
    }

    /**
     * Ortsangaben aus Terminen, die keinem Ort zugeordnet werden konnten.
     *
     * @return Collection<int, object{location_raw: string, total: int, next_at: string|null}>
     */
    #[Computed]
    public function unmatched(): Collection
    {
        return Event::query()
            ->selectRaw('location_raw, count(*) as total, max(starts_at) as next_at')
            ->whereNull('location_id')
            ->whereNotNull('location_raw')
            ->where('location_raw', '!=', '')
            ->groupBy('location_raw')
            ->orderByDesc('total')
            ->limit(50)
            ->toBase()
            ->get();
    }

    /**
     * @return list<array{name: string, address: string|null, lat: float, lng: float}>
     */
    #[Computed]
    public function mapPoints(): array
    {
        return Location::query()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->get()
            ->map(fn (Location $l) => ['name' => $l->name, 'address' => $l->address, 'lat' => (float) $l->latitude, 'lng' => (float) $l->longitude])
            ->values()
            ->all();
    }

    public function create(string $fromRaw = ''): void
    {
        $this->resetForm();

        if ($fromRaw !== '') {
            // Erster Teil einer Angabe wie "Gemeindehaus, Kirchstr. 3, Musterstadt" als Name
            $parts = array_map('trim', explode(',', $fromRaw, 2));
            $this->name = $parts[0];
            $this->address = $parts[1] ?? '';
            $this->aliases = $fromRaw !== $parts[0] ? $fromRaw : '';
        }

        Flux::modal('location-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $location = Location::findOrFail($id);

        $this->editingId = $location->id;
        $this->name = $location->name;
        $this->slug = $location->slug;
        $this->aliases = implode("\n", $location->aliases ?? []);
        $this->address = (string) $location->address;
        $this->description = (string) $location->description;
        $this->url = (string) $location->url;
        $this->fillProfile($location);
        $this->latitude = $location->latitude;
        $this->longitude = $location->longitude;

        Flux::modal('location-form')->show();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('locations', 'slug')->ignore($this->editingId)],
            'aliases' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            ...$this->profileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'Name',
            'slug' => 'Kurzname',
            'address' => 'Adresse',
            'url' => 'Website',
            'latitude' => 'Breitengrad',
            'longitude' => 'Längengrad',
            ...$this->profileAttributes(),
        ];
    }

    public function save(): void
    {
        $data = $this->validate();
        unset($data['logo'], $data['social_links']);

        $data['aliases'] = preg_split('/\R/u', $data['aliases'] ?? '') ?: [];
        $data['slug'] = $data['slug'] ?: Location::uniqueSlug($data['name'], $this->editingId);

        foreach (['address', 'description', 'url'] as $key) {
            $data[$key] = filled($data[$key]) ? $data[$key] : null;
        }

        $location = $this->editingId ? Location::findOrFail($this->editingId) : new Location;
        $location->fill($data);
        $this->applyProfile($location);
        $location->save();

        Flux::modal('location-form')->close();
        Flux::toast(
            text: trans_choice('{0} Noch keine Termine zugeordnet.|{1} 1 Termin zugeordnet.|[2,*] :count Termine zugeordnet.', $location->events()->count()),
            heading: __('Ort „:name“ gespeichert', ['name' => $location->name]),
            variant: 'success',
        );

        $this->resetForm();
    }

    public function geocode(Geocoder $geocoder): void
    {
        $query = $this->address ?: $this->name;

        if (blank($query)) {
            $this->addError('address', __('Bitte zuerst eine Adresse eingeben.'));

            return;
        }

        $result = $geocoder->lookup($query);

        if ($result === null) {
            $this->addError('address', __('Zu dieser Adresse wurden keine Koordinaten gefunden. Der Punkt kann auch direkt auf der Karte gesetzt werden.'));

            return;
        }

        $this->resetErrorBag('address');
        $this->latitude = $result['lat'];
        $this->longitude = $result['lng'];
    }

    public function startAssign(string $raw): void
    {
        $this->assignRaw = $raw;
        $this->assignLocationId = null;
        Flux::modal('assign-alias')->show();
    }

    public function assign(): void
    {
        $this->validate(['assignLocationId' => ['required', 'exists:locations,id']], [], ['assignLocationId' => 'Ort']);

        $location = Location::findOrFail($this->assignLocationId);
        $location->aliases = [...($location->aliases ?? []), $this->assignRaw];
        $location->save();

        Flux::modal('assign-alias')->close();
        Flux::toast(text: __('„:raw“ wird jetzt „:name“ zugeordnet.', ['raw' => $this->assignRaw, 'name' => $location->name]), variant: 'success');
        $this->reset(['assignRaw', 'assignLocationId']);
    }

    public function rematch(LocationMatcher $matcher): void
    {
        $count = $matcher->rematchAll();
        Flux::toast(text: trans_choice('{0} Keine Änderungen.|{1} 1 Termin neu zugeordnet.|[2,*] :count Termine neu zugeordnet.', $count), variant: 'success');
    }

    public function delete(int $id): void
    {
        $location = Location::findOrFail($id);
        $location->delete();

        Flux::modal('delete-location-'.$id)->close();
        Flux::toast(text: __('Ort „:name“ gelöscht.', ['name' => $location->name]));
    }

    private function resetForm(): void
    {
        $this->resetProfile();
        $this->reset(['editingId', 'name', 'slug', 'aliases', 'address', 'description', 'url', 'latitude', 'longitude']);
        $this->resetValidation();
    }
}; ?>

<div class="space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Orte') }}</flux:heading>
            <flux:subheading>{{ __('Termine werden anhand von Name und Aliassen automatisch einem Ort zugeordnet.') }}</flux:subheading>
        </div>

        <div class="flex gap-2">
            <flux:button wire:click="rematch" icon="arrow-left-right" :tooltip="__('Alle Termine neu zuordnen')">{{ __('Neu zuordnen') }}</flux:button>
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neuer Ort') }}</flux:button>
        </div>
    </div>

    @if (count($this->mapPoints))
        <div wire:ignore wire:key="overview-{{ md5(json_encode($this->mapPoints)) }}"
             x-data="locationsOverview({{ Js::encode($this->mapPoints) }})"
             class="relative h-72 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
            <div x-ref="map" class="size-full"></div>
            <x-map-consent />
        </div>
    @endif

    <div class="space-y-4">
        <flux:input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Orte durchsuchen …')" class="max-w-sm" clearable />

        <flux:table>
            <flux:table.columns>
                <x-sort-column column="name" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Ort') }}</x-sort-column>
                <flux:table.column>{{ __('Erkannt an') }}</flux:table.column>
                <x-sort-column column="map" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Karte') }}</x-sort-column>
                <x-sort-column column="events" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Termine') }}</x-sort-column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->locations as $location)
                    <flux:table.row :key="$location->id">
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $location->name }}</div>
                            @if ($location->address)
                                <div class="max-w-72 truncate text-xs text-zinc-500">{{ $location->address }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex max-w-96 flex-wrap gap-1">
                                <flux:badge size="sm">{{ $location->name }}</flux:badge>
                                @foreach ($location->aliases ?? [] as $alias)
                                    <flux:badge size="sm" color="zinc" class="max-w-64"><span class="truncate">{{ $alias }}</span></flux:badge>
                                @endforeach
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($location->latitude !== null)
                                <flux:link :href="$location->mapUrl()" target="_blank" class="text-sm">
                                    {{ number_format($location->latitude, 5, ',', '') }}, {{ number_format($location->longitude, 5, ',', '') }}
                                </flux:link>
                            @else
                                <flux:badge size="sm" color="amber" icon="map-pin">{{ __('fehlt') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $location->upcoming_count }} / {{ $location->events_count }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown>
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $location->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="edit({{ $location->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                    <flux:modal.trigger :name="'delete-location-'.$location->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'delete-location-'.$location->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('Ort löschen?') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('„:name“ wird gelöscht. Die Termine bleiben erhalten, verlieren aber die Zuordnung.', ['name' => $location->name]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $location->id }})">{{ __('Löschen') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="py-8 text-center">
                            <flux:text>{{ $search ? __('Keine Orte gefunden.') : __('Noch keine Orte angelegt.') }}</flux:text>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    @if ($this->unmatched->isNotEmpty())
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Ortsangaben ohne Zuordnung') }}</flux:heading>
                <flux:subheading>{{ __('Diese Ortsangaben aus Terminen passen zu keinem Ort. Legen Sie einen neuen Ort an oder ergänzen Sie einen bestehenden um einen Alias.') }}</flux:subheading>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Ortsangabe im Termin') }}</flux:table.column>
                    <flux:table.column>{{ __('Termine') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->unmatched as $row)
                        <flux:table.row :key="md5($row->location_raw)">
                            <flux:table.cell><span class="block max-w-xl truncate" title="{{ $row->location_raw }}">{{ $row->location_raw }}</span></flux:table.cell>
                            <flux:table.cell>{{ $row->total }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:dropdown>
                                    <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $row->location_raw])" />
                                    <flux:menu>
                                        <flux:menu.item icon="plus" wire:click="create({{ \Illuminate\Support\Js::from($row->location_raw) }})">{{ __('Neuer Ort') }}</flux:menu.item>
                                        <flux:menu.item icon="link" wire:click="startAssign({{ \Illuminate\Support\Js::from($row->location_raw) }})">{{ __('Zuordnen') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif

    <flux:modal name="location-form" class="w-full md:w-[48rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Ort bearbeiten') : __('Neuer Ort') }}</flux:heading>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required />
                <flux:input wire:model="slug" :label="__('Kurzname (URL)')" :placeholder="__('automatisch')" />
            </div>

            <flux:textarea wire:model="aliases" :label="__('Aliasse')" rows="3"
                :description="__('Weitere Schreibweisen, eine pro Zeile. Ein Termin wird zugeordnet, wenn seine Ortsangabe den Namen oder einen Alias als ganze Wörter enthält (Groß-/Kleinschreibung egal).')" />

            <flux:separator :text="__('Öffentliche Seite')" />

            <flux:textarea wire:model="description" :label="__('Beschreibung')" rows="4" :description="__('Steht auf der Seite des Orts und bei seinen Terminen, z. B. Hinweise zur Anfahrt oder Barrierefreiheit.')" />
            <flux:input wire:model="url" type="url" :label="__('Website')" placeholder="https://" />
            @include('partials.admin.profile-fields')

            <flux:separator :text="__('Lage')" />

            <flux:field>
                <flux:label>{{ __('Adresse') }}</flux:label>
                <flux:input.group>
                    <flux:input wire:model="address" wire:keydown.enter.prevent="geocode" :placeholder="__('Straße, PLZ Ort')" />
                    <flux:button icon="search" wire:click="geocode" wire:loading.attr="disabled" wire:target="geocode">{{ __('Auf Karte finden') }}</flux:button>
                </flux:input.group>
                <flux:error name="address" />
                {{-- Quellenhinweis, von der Nominatim-Nutzungsrichtlinie verlangt --}}
                <flux:text size="sm">
                    {{ __('Adresssuche über :service, Daten ©', ['service' => config('calendar.geocoder_name')]) }}
                    <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener" class="text-accent-content underline decoration-current/30 underline-offset-2 hover:decoration-current">{{ __('OpenStreetMap-Mitwirkende') }}</a>
                    ({{ __('ODbL') }})
                </flux:text>
            </flux:field>

            <div x-data="locationPicker($wire.$entangle('latitude', true), $wire.$entangle('longitude', true))" class="space-y-3">
                <div wire:ignore class="relative h-72 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                    <div x-ref="map" class="size-full"></div>
                    <x-map-consent />
                </div>
                <flux:text size="sm">{{ __('Klicken Sie in die Karte, um den Ort zu markieren, oder verschieben Sie den Marker.') }}</flux:text>

                <div class="grid items-end gap-4 sm:grid-cols-[1fr_1fr_auto]">
                    <flux:input wire:model.live.blur="latitude" type="number" step="any" :label="__('Breitengrad')" placeholder="51.1657" />
                    <flux:input wire:model.live.blur="longitude" type="number" step="any" :label="__('Längengrad')" placeholder="10.4515" />
                    <flux:button variant="ghost" icon="x" x-on:click="clear()">{{ __('Entfernen') }}</flux:button>
                </div>
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="assign-alias" class="w-full md:w-[32rem]">
        <form wire:submit="assign" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Ortsangabe zuordnen') }}</flux:heading>
                <flux:text class="mt-2">{{ __('„:raw“ wird dem gewählten Ort als Alias hinzugefügt.', ['raw' => $assignRaw]) }}</flux:text>
            </div>

            <flux:select wire:model="assignLocationId" :label="__('Ort')" :placeholder="__('Ort auswählen …')">
                @foreach (\App\Models\Location::orderBy('name')->get(['id', 'name']) as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="link">{{ __('Zuordnen') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
