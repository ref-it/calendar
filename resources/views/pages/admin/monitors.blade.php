<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Canteen;
use App\Models\Group;
use App\Models\Location;
use App\Models\Monitor;
use App\Models\Slide;
use App\Models\Tag;
use App\Services\Monitors\DwdStations;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Monitore')] class extends Component {
    use AssignsOidcGroups;

    public ?int $editingId = null;

    public string $name = '';
    /** @var list<string> */
    public array $slides = ['events'];
    public int $slide_duration = 12;
    public string $theme = 'dark';
    public string $locale = 'de';
    /** @var list<string> */
    public array $group_ids = [];
    /** @var list<string> */
    public array $location_ids = [];
    /** @var list<string> */
    public array $tag_ids = [];
    /** @var list<string> */
    public array $bar_group_ids = [];
    /** @var list<string> */
    public array $bar_location_ids = [];
    public int $event_days = 14;
    public int $event_limit = 10;
    public string $dwd_station_id = '';
    public string $stationSearch = '';
    public string $nina_ars = '';
    public string $closed_messages = '';
    /** @var list<string> */
    public array $canteen_ids = [];
    /** @var list<string> */
    public array $media_ids = [];

    /**
     * @return Collection<int, Monitor>
     */
    #[Computed]
    public function monitors(): Collection
    {
        return Monitor::query()->manageableBy($this->user())->orderBy('name')->get();
    }

    /**
     * @return list<array{id: string, name: string, lat: float, lon: float}>
     */
    #[Computed]
    public function stations(): array
    {
        return mb_strlen(trim($this->stationSearch)) >= 2 ? app(DwdStations::class)->search($this->stationSearch, 8) : [];
    }

    #[Computed]
    public function stationName(): ?string
    {
        return $this->dwd_station_id !== '' ? (app(DwdStations::class)->find($this->dwd_station_id)['name'] ?? null) : null;
    }

    public function create(): void
    {
        $this->resetForm();
        $this->fillOidcGroups(null, exists: false);
        $this->closed_messages = implode("\n", Monitor::defaultClosedMessages($this->locale));
        Flux::modal('monitor-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $monitor = Monitor::manageableBy($this->user())->with(['canteens', 'mediaSlides'])->findOrFail($id);

        $this->editingId = $monitor->id;
        $this->fillOidcGroups($monitor->oidc_groups, exists: true);
        $this->name = $monitor->name;
        $this->slides = $monitor->slides;
        $this->slide_duration = $monitor->slide_duration;
        $this->theme = $monitor->theme;
        $this->locale = $monitor->locale;
        $this->group_ids = array_map('strval', $monitor->group_ids ?? []);
        $this->location_ids = array_map('strval', $monitor->location_ids ?? []);
        $this->tag_ids = array_map('strval', $monitor->tag_ids ?? []);
        $this->bar_group_ids = array_map('strval', $monitor->bar_group_ids ?? []);
        $this->bar_location_ids = array_map('strval', $monitor->bar_location_ids ?? []);
        $this->closed_messages = implode("\n", $monitor->closedMessages());
        $this->event_days = $monitor->event_days;
        $this->event_limit = $monitor->event_limit;
        $this->dwd_station_id = (string) $monitor->dwd_station_id;
        $this->nina_ars = (string) $monitor->nina_ars;
        $this->canteen_ids = $monitor->canteens->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->media_ids = $monitor->mediaSlides->pluck('id')->map(fn ($id) => (string) $id)->all();

        Flux::modal('monitor-form')->show();
    }

    public function updatingLocale(string $locale): void
    {
        if (array_key_exists($locale, Monitor::LOCALES) && $this->closed_messages === implode("\n", Monitor::defaultClosedMessages($this->locale))) {
            $this->closed_messages = implode("\n", Monitor::defaultClosedMessages($locale));
        }
    }

    public function selectStation(string $id): void
    {
        $this->dwd_station_id = $id;
        $this->stationSearch = '';
    }

    public function clearStation(): void
    {
        $this->dwd_station_id = '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...$this->oidcGroupRules(),
            'name' => ['required', 'string', 'max:255'],
            'slides' => ['array', 'min:1'],
            'slides.*' => [Rule::in(array_keys(Monitor::SLIDES))],
            'slide_duration' => ['integer', 'min:3', 'max:300'],
            'theme' => [Rule::in(array_keys(Monitor::THEMES))],
            'locale' => [Rule::in(array_keys(Monitor::LOCALES))],
            'group_ids.*' => ['integer', 'exists:groups,id'],
            'location_ids.*' => ['integer', 'exists:locations,id'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'bar_group_ids.*' => ['integer', 'exists:groups,id'],
            'bar_location_ids.*' => ['integer', 'exists:locations,id'],
            'event_days' => ['integer', 'min:1', 'max:365'],
            'event_limit' => ['integer', 'min:1', 'max:50'],
            'dwd_station_id' => ['nullable', 'string', 'max:8'],
            'nina_ars' => ['nullable', 'digits:12'],
            'closed_messages' => ['nullable', 'string', 'max:5000'],
            'canteen_ids.*' => ['integer', 'exists:canteens,id'],
            'media_ids.*' => ['integer', 'exists:slides,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'Name',
            'oidc_groups' => 'OIDC-Gruppen',
            'oidc_group_choices' => 'Verwaltet von',
            'slides' => 'Inhalte',
            'slide_duration' => 'Anzeigedauer',
            'event_days' => 'Zeitraum',
            'event_limit' => 'Anzahl',
            'nina_ars' => 'Regionalschlüssel',
        ];
    }

    public function save(): void
    {
        $this->validate();

        $ids = fn (array $values) => $values === [] ? null : array_map('intval', $values);

        $monitor = $this->editingId ? Monitor::manageableBy($this->user())->findOrFail($this->editingId) : new Monitor;
        $monitor->fill([
            'name' => $this->name,
            'oidc_groups' => $this->resolveOidcGroups($monitor->oidc_groups),
            'slides' => array_values($this->slides),
            'slide_duration' => $this->slide_duration,
            'theme' => $this->theme,
            'locale' => $this->locale,
            'group_ids' => $ids($this->group_ids),
            'location_ids' => $ids($this->location_ids),
            'tag_ids' => $ids($this->tag_ids),
            'bar_group_ids' => $ids($this->bar_group_ids),
            'bar_location_ids' => $ids($this->bar_location_ids),
            'event_days' => $this->event_days,
            'event_limit' => $this->event_limit,
            'dwd_station_id' => $this->dwd_station_id ?: null,
            'nina_ars' => $this->nina_ars ?: null,
            'closed_messages' => array_values(array_filter(array_map('trim', explode("\n", $this->closed_messages)))),
        ]);
        $monitor->token ??= Monitor::newToken();
        $monitor->saveQuietly();
        $monitor->canteens()->sync(array_map('intval', $this->canteen_ids));
        $manageable = Slide::manageableBy($this->user())->pluck('id');
        $monitor->mediaSlides()->sync($monitor->mediaSlides()->pluck('slides.id')->diff($manageable)
            ->merge($manageable->intersect(array_map('intval', $this->media_ids)))->unique()->values()->all());
        $monitor->notify();

        Flux::modal('monitor-form')->close();
        Flux::toast(text: __('Monitor „:name“ gespeichert.', ['name' => $monitor->name]), variant: 'success');
        $this->resetForm();
    }

    public function regenerate(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->notify();
        $monitor->token = Monitor::newToken();
        $monitor->saveQuietly();

        Flux::modal('regenerate-monitor-'.$id)->close();
        Flux::toast(text: __('Neue Adresse für „:name“ erzeugt. Die alte Adresse funktioniert nicht mehr.', ['name' => $monitor->name]));
    }

    public function delete(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->delete();

        Flux::modal('delete-monitor-'.$id)->close();
        Flux::toast(text: __('Monitor „:name“ gelöscht.', ['name' => $monitor->name]));
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetValidation();
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Monitore') }}</flux:heading>
            <flux:subheading>{{ __('Bildschirme mit wechselnden Folien: Termine, Wetter, Mensa, Bilder und Videos sowie Warnungen.') }}</flux:subheading>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->oidcGroups() !== [])
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neuer Monitor') }}</flux:button>
        @endif
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Monitor') }}</flux:table.column>
            <flux:table.column>{{ __('Inhalte') }}</flux:table.column>
            <flux:table.column>{{ __('Zuletzt erreichbar') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->monitors as $monitor)
                <flux:table.row :key="$monitor->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-800 dark:text-white">{{ $monitor->name }}</div>
                        <div class="text-xs text-zinc-500">{{ \App\Models\Monitor::THEMES[$monitor->theme] ?? $monitor->theme }}, {{ \App\Models\Monitor::LOCALES[$monitor->locale] ?? $monitor->locale }}, {{ trans_choice(':count Sekunde pro Folie|:count Sekunden pro Folie', $monitor->slide_duration) }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex max-w-xl flex-wrap gap-1">
                            @foreach ($monitor->slides as $slide)
                                <flux:badge size="sm">{{ \App\Models\Monitor::SLIDES[$slide] ?? $slide }}</flux:badge>
                            @endforeach
                            @if ($monitor->nina_ars)
                                <flux:badge size="sm" color="amber" icon="triangle-exclamation-point">{{ __('Warnungen') }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($monitor->last_seen_at && $monitor->last_seen_at->gt(now()->subMinutes(10)))
                            <flux:badge size="sm" color="green" icon="monitor">{{ __('online') }}</flux:badge>
                        @elseif ($monitor->last_seen_at)
                            <span title="{{ $monitor->last_seen_at->isoFormat('LLL') }}">{{ $monitor->last_seen_at->diffForHumans() }}</span>
                        @else
                            <flux:text>{{ __('noch nie') }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $monitor->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $monitor->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                <flux:menu.item icon="external-link" :href="$monitor->url()" target="_blank">{{ __('Anzeige öffnen') }}</flux:menu.item>
                                <flux:modal.trigger :name="'regenerate-monitor-'.$monitor->id">
                                    <flux:menu.item icon="refresh-cw">{{ __('Neue Adresse erzeugen') }}</flux:menu.item>
                                </flux:modal.trigger>
                                <flux:modal.trigger :name="'delete-monitor-'.$monitor->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'regenerate-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Neue Adresse erzeugen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('Die bisherige Adresse von „:name“ funktioniert danach nicht mehr. Der Bildschirm muss mit der neuen Adresse eingerichtet werden.', ['name' => $monitor->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="primary" icon="refresh-cw" wire:click="regenerate({{ $monitor->id }})">{{ __('Neue Adresse') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>

                        <flux:modal :name="'delete-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Monitor löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('„:name“ wird gelöscht. Der Bildschirm zeigt danach nichts mehr an.', ['name' => $monitor->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $monitor->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Monitore angelegt.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="monitor-form" class="w-full md:w-[44rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Monitor bearbeiten') : __('Neuer Monitor') }}</flux:heading>

            @if ($editingId)
                <flux:input :value="\App\Models\Monitor::manageableBy(auth()->user())->find($editingId)?->url()" readonly copyable :label="__('Adresse der Anzeige')"
                    :description:trailing="__('Im Vollbild-Browser des Bildschirms öffnen. Wer die Adresse kennt, kann die Anzeige sehen.')" />
            @endif

            <flux:input wire:model="name" :label="__('Name')" :placeholder="__('z. B. Foyer Mensa')" required />

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:select wire:model="theme" :label="__('Farbschema')">
                    @foreach (\App\Models\Monitor::THEMES as $key => $label)
                        <flux:select.option :value="$key">{{ __($label) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="locale" :label="__('Sprache')">
                    @foreach (\App\Models\Monitor::LOCALES as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="slide_duration" type="number" min="3" max="300" :label="__('Anzeigedauer je Folie (Sekunden)')" />
            </div>

            @include('partials.admin.oidc-groups')

            <flux:checkbox.group wire:model="slides" :label="__('Inhalte')">
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\Monitor::SLIDES as $key => $label)
                        <flux:checkbox :value="$key" :label="__($label)" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <flux:separator :text="__('Termine')" />

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="event_days" type="number" min="1" max="365" :label="__('Zeitraum (Tage)')" />
                <flux:input wire:model="event_limit" type="number" min="1" max="50" :label="__('Höchstens anzeigen')" />
            </div>

            <flux:text size="sm">{{ __('Ohne Auswahl werden alle öffentlichen Termine gezeigt. Ist in mehreren Listen etwas ausgewählt, muss ein Termin zu jeder passen.') }}</flux:text>

            @php($groups = Group::query()->ordered()->orderBy('name')->get(['id', 'name']))
            @php($locations = Location::query()->orderBy('name')->get(['id', 'name']))
            <div class="space-y-4">
                @foreach ([
                    'group_ids' => [__('Gruppen'), $groups],
                    'location_ids' => [__('Orte'), $locations],
                    'tag_ids' => [__('Tags'), Tag::query()->orderBy('name')->get(['id', 'name'])],
                ] as $field => [$label, $options])
                    <flux:checkbox.group wire:model="{{ $field }}" :label="$label">
                        <div class="grid max-h-36 items-start gap-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 sm:grid-cols-2 dark:border-zinc-600">
                            @forelse ($options as $option)
                                <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                            @empty
                                <flux:text size="sm">—</flux:text>
                            @endforelse
                        </div>
                    </flux:checkbox.group>
                @endforeach
            </div>

            <flux:separator :text="__('Bar')" />

            <flux:text size="sm">{{ __('Gilt für Happy Hours, letzte Runde und Schließung. Ohne Auswahl werden alle öffentlichen Gruppen berücksichtigt. Ist in beiden Listen etwas ausgewählt, muss der Termin zu beiden passen.') }}</flux:text>

            <div class="space-y-4">
                @foreach ([
                    'bar_group_ids' => [__('Gruppen'), $groups],
                    'bar_location_ids' => [__('Orte'), $locations],
                ] as $field => [$label, $options])
                    <flux:checkbox.group wire:model="{{ $field }}" :label="$label">
                        <div class="grid max-h-36 items-start gap-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 sm:grid-cols-2 dark:border-zinc-600">
                            @forelse ($options as $option)
                                <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                            @empty
                                <flux:text size="sm">—</flux:text>
                            @endforelse
                        </div>
                    </flux:checkbox.group>
                @endforeach
            </div>

            <flux:textarea wire:model="closed_messages" rows="6" :label="__('Sprüche für „Wir haben geschlossen“')"
                :description:trailing="__('Einer pro Zeile, bei jedem Durchlauf wird zufällig einer gezeigt. Leer lassen für keine Sprüche.')" />

            <flux:separator :text="__('Wetter')" />

            <flux:field>
                <flux:label>{{ __('Wetterstation des Deutschen Wetterdienstes') }}</flux:label>
                @if ($this->stationName)
                    <div class="flex items-center gap-2">
                        <flux:badge icon="sun">{{ $this->stationName }} ({{ $dwd_station_id }})</flux:badge>
                        <flux:button size="sm" variant="subtle" icon="x" wire:click="clearStation" :aria-label="__('Station entfernen')" />
                    </div>
                @endif
                <flux:input wire:model.live.debounce.300ms="stationSearch" icon="magnifying-glass" :placeholder="__('Ort oder Stationskennung suchen, z. B. Ilmenau')" />
                @if ($this->stations !== [])
                    <div class="mt-1 divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-600">
                        @foreach ($this->stations as $station)
                            <button type="button" wire:click="selectStation(@js($station['id']))" class="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                <span>{{ $station['name'] }}</span>
                                <span class="text-xs text-zinc-500">{{ $station['id'] }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </flux:field>

            <flux:separator :text="__('Mensa')" />

            @php($canteens = Canteen::query()->orderBy('name')->get(['id', 'name']))
            @if ($canteens->isEmpty())
                <flux:text size="sm">
                    {{ __('Noch keine Mensen angelegt.') }}
                    @can('admin')
                        <flux:link :href="route('admin.canteens')" wire:navigate>{{ __('Mensen verwalten') }}</flux:link>
                    @endcan
                </flux:text>
            @else
                <flux:checkbox.group wire:model="canteen_ids">
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($canteens as $canteen)
                            <flux:checkbox :value="(string) $canteen->id" :label="$canteen->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif

            <flux:separator :text="__('Bilder und Videos')" />

            @php($media = Slide::query()->manageableBy(auth()->user())->orderBy('name')->get(['id', 'name', 'type']))
            @if ($media->isEmpty())
                <flux:text size="sm">{{ __('Noch keine Bilder oder Videos hochgeladen.') }} <flux:link :href="route('admin.slides')" wire:navigate>{{ __('Bilder und Videos verwalten') }}</flux:link></flux:text>
            @else
                <flux:checkbox.group wire:model="media_ids">
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($media as $item)
                            <flux:checkbox :value="(string) $item->id" :label="$item->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif

            <flux:separator :text="__('Warnungen')" />

            <flux:input wire:model="nina_ars" :label="__('Amtlicher Regionalschlüssel für NINA-Warnungen')" placeholder="160700000000" maxlength="12">
                <x-slot name="description">
                    {{ __('Zwölfstelliger Schlüssel des Landkreises, z. B. 160700000000 für den Ilm-Kreis. Leer lassen, um keine Warnungen zu zeigen.') }}
                </x-slot>
            </flux:input>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
