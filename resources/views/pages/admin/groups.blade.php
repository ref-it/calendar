<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Livewire\Concerns\EditsProfile;
use App\Livewire\Concerns\ReordersRecords;
use App\Livewire\Concerns\SortsTable;
use App\Livewire\Concerns\SyncsGroups;
use App\Models\Group;
use App\Services\CalDav\CalDavClient;
use App\Services\CalDav\CalDavException;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Gruppen')] class extends Component {
    use AssignsOidcGroups;
    use EditsProfile;
    use ReordersRecords;
    use SortsTable;
    use SyncsGroups;

    public ?int $editingId = null;

    public string $name = '';
    public string $slug = '';
    public string $description = '';
    public string $url = '';
    public string $color = '#2563eb';
    public string $caldav_url = '';
    public string $caldav_username = '';
    public string $caldav_password = '';
    public bool $is_public = true;

    public ?string $testResult = null;
    public bool $testFailed = false;

    /**
     * @return Collection<int, Group>
     */
    #[Computed]
    public function groups(): Collection
    {
        return $this->applySort(
            Group::query()->withCount(['events', 'events as upcoming_count' => fn ($q) => $q->upcoming()]),
            fn ($q) => $q->ordered(),
        )->orderBy('name')->get();
    }

    protected function sortable(): array
    {
        return ['name' => 'name', 'events' => 'upcoming_count', 'synced' => 'last_synced_at'];
    }

    /**
     * @return Builder<Group>
     */
    protected function reorderQuery(): Builder
    {
        return Group::query()->ordered();
    }

    public function create(): void
    {
        $this->resetForm();
        Flux::modal('group-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $group = Group::findOrFail($id);

        $this->editingId = $group->id;
        $this->name = $group->name;
        $this->slug = $group->slug;
        $this->description = (string) $group->description;
        $this->url = (string) $group->url;
        $this->fillProfile($group);
        $this->color = $group->color;
        $this->caldav_url = (string) $group->caldav_url;
        $this->caldav_username = (string) $group->caldav_username;
        $this->is_public = $group->is_public;
        $this->fillOidcGroups($group->oidc_groups, exists: true);

        Flux::modal('group-form')->show();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('groups', 'slug')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'caldav_url' => ['nullable', 'url:http,https', 'max:2048'],
            'caldav_username' => ['nullable', 'string', 'max:255'],
            'caldav_password' => ['nullable', 'string', 'max:255'],
            'is_public' => ['boolean'],
            ...$this->oidcGroupRules(),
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
            'color' => 'Farbe',
            'caldav_url' => 'Kalender-Adresse',
            'caldav_username' => 'Benutzername',
            'caldav_password' => 'App-Passwort',
            'url' => 'Website',
            'oidc_groups' => 'OIDC-Gruppen',
            ...$this->profileAttributes(),
        ];
    }

    public function save(): void
    {
        $data = $this->validate();
        unset($data['logo'], $data['social_links']);

        $data['description'] = filled($data['description']) ? $data['description'] : null;
        $data['url'] = filled($data['url']) ? $data['url'] : null;
        $data['caldav_url'] = filled($data['caldav_url']) ? CalDavClient::normalizeUrl($data['caldav_url']) : null;
        $data['slug'] = $data['slug'] ?: Group::uniqueSlug($data['name'], $this->editingId);

        // Ein leeres Passwortfeld behält das gespeicherte Passwort.
        if (blank($data['caldav_password'])) {
            unset($data['caldav_password']);
        }

        $group = $this->editingId ? Group::findOrFail($this->editingId) : new Group;
        $data['oidc_groups'] = $this->resolveOidcGroups($group->oidc_groups);
        $group->fill($data);

        if (! $group->exists) {
            $group->sort_order = (int) Group::max('sort_order') + 1;
        }

        $this->applyProfile($group);
        $group->save();
        $isNew = $group->wasRecentlyCreated;
        $urlChanged = $group->wasChanged('caldav_url');

        Flux::modal('group-form')->close();
        Flux::toast(text: __('Gruppe „:name“ gespeichert.', ['name' => $group->name]), variant: 'success');

        if ($group->hasCalendar() && ($isNew || $urlChanged)) {
            $this->syncGroup($group->id);
        }

        $this->resetForm();
    }

    public function testConnection(CalDavClient $client): void
    {
        $this->validateOnly('caldav_url');
        $this->testResult = null;

        $group = $this->editingId ? Group::findOrFail($this->editingId) : new Group;
        $group->caldav_url = $this->caldav_url;
        $group->caldav_username = $this->caldav_username ?: null;

        if (filled($this->caldav_password)) {
            $group->caldav_password = $this->caldav_password;
        }

        try {
            $this->testResult = $client->test($group);
            $this->testFailed = false;
        } catch (CalDavException $e) {
            $this->testResult = $e->getMessage();
            $this->testFailed = true;
        }
    }

    public function delete(int $id): void
    {
        $group = Group::findOrFail($id);
        $group->delete();

        Flux::modal('delete-group-'.$id)->close();
        Flux::toast(text: __('Gruppe „:name“ und ihre Termine wurden gelöscht.', ['name' => $group->name]));
    }

    private function resetForm(): void
    {
        $this->resetProfile();
        $this->reset(['editingId', 'name', 'slug', 'description', 'url', 'color', 'caldav_url', 'caldav_username', 'caldav_password', 'is_public', 'oidc_groups', 'oidc_group_choices', 'testResult', 'testFailed']);
        $this->resetValidation();
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Gruppen') }}</flux:heading>
            <flux:subheading>{{ __('Jede Gruppe kann mit einem CalDAV-Kalender aus Nextcloud verknüpft werden. Die Reihenfolge hier gilt auch für Filter und Übersichten; ändern lässt sie sich per Ziehen.') }}</flux:subheading>
        </div>

        <div class="flex gap-2">
            <flux:button wire:click="syncAll" icon="refresh-cw" wire:loading.attr="disabled" wire:target="syncAll">{{ __('Alle synchronisieren') }}</flux:button>
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neue Gruppe') }}</flux:button>
        </div>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column class="w-8"><span class="sr-only">{{ __('Reihenfolge') }}</span></flux:table.column>
            <x-sort-column column="name" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Gruppe') }}</x-sort-column>
            <flux:table.column>{{ __('Kalender') }}</flux:table.column>
            <x-sort-column column="events" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Termine') }}</x-sort-column>
            <x-sort-column column="synced" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Letzte Synchronisation') }}</x-sort-column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows :wire:sort="$sortBy === '' ? 'reorder' : null" wire:key="groups-{{ $sortBy ?: 'manual' }}">
            @forelse ($this->groups as $group)
                <flux:table.row :key="$group->id" wire:sort:item="{{ $group->id }}">
                    <flux:table.cell>
                        @if ($sortBy === '')
                            <span wire:sort:handle class="flex cursor-grab items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing dark:hover:text-zinc-200" title="{{ __('Ziehen zum Verschieben') }}">
                                <flux:icon name="grip-vertical" class="size-5" />
                            </span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex items-center gap-3">
                            <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $group->color }}"></span>
                            <div>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $group->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $group->slug }}</div>
                            </div>
                            @unless ($group->is_public)
                                <flux:badge size="sm" color="zinc" icon="eye-off">{{ __('nicht öffentlich') }}</flux:badge>
                            @endunless
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($group->hasCalendar())
                            <span class="block max-w-64 truncate" title="{{ $group->caldav_url }}">{{ parse_url($group->caldav_url, PHP_URL_HOST) }}</span>
                        @else
                            <flux:text>—</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <span title="{{ __('anstehend / gesamt') }}">{{ $group->upcoming_count }} / {{ $group->events_count }}</span>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($group->last_sync_error)
                            <flux:tooltip :content="$group->last_sync_error">
                                <flux:badge size="sm" color="red" icon="triangle-exclamation-point">{{ __('Fehler') }}</flux:badge>
                            </flux:tooltip>
                        @elseif ($group->last_synced_at)
                            <span title="{{ $group->last_synced_at->isoFormat('LLL') }}">{{ $group->last_synced_at->diffForHumans() }}</span>
                        @else
                            <flux:text>—</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $group->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $group->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                @if ($sortBy === '')
                                    @unless ($loop->first)
                                        <flux:menu.item icon="arrow-up" wire:click="move({{ $group->id }}, -1)">{{ __('Nach oben') }}</flux:menu.item>
                                    @endunless
                                    @unless ($loop->last)
                                        <flux:menu.item icon="arrow-down" wire:click="move({{ $group->id }}, 1)">{{ __('Nach unten') }}</flux:menu.item>
                                    @endunless
                                @endif
                                @if ($group->hasCalendar())
                                    <flux:menu.item icon="refresh-cw" wire:click="syncGroup({{ $group->id }})">{{ __('Synchronisieren') }}</flux:menu.item>
                                @endif
                                <flux:modal.trigger :name="'delete-group-'.$group->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'delete-group-'.$group->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Gruppe löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('„:name“ wird mitsamt allen :count Terminen gelöscht. Der Nextcloud-Kalender bleibt unverändert.', ['name' => $group->name, 'count' => $group->events_count]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $group->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Gruppen angelegt.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="group-form" class="w-full md:w-[40rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Gruppe bearbeiten') : __('Neue Gruppe') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
                <flux:input wire:model="name" :label="__('Name')" required />
                <flux:field>
                    <flux:label>{{ __('Farbe') }}</flux:label>
                    <input type="color" wire:model="color" class="h-10 w-16 cursor-pointer rounded-lg border border-zinc-200 bg-white p-1 dark:border-zinc-600 dark:bg-zinc-700" />
                    <flux:error name="color" />
                </flux:field>
            </div>

            <flux:input wire:model="slug" :label="__('Kurzname (URL)')" :placeholder="__('automatisch')" :description:trailing="__('Wird in Filter- und Einbettungs-Links verwendet.')" />

            <flux:switch wire:model="is_public" :label="__('Im öffentlichen Kalender anzeigen')" align="left" />

            @include('partials.admin.oidc-groups', ['description' => __('Kommagetrennt. Mitglieder dieser Gruppen beim Identity Provider dürfen die Bar-Einstellungen der Termine verwalten und den Kalender synchronisieren.')])

            <flux:separator :text="__('Öffentliche Seite')" />

            <flux:textarea wire:model="description" :label="__('Beschreibung')" rows="4" />
            <flux:input wire:model="url" type="url" :label="__('Website')" placeholder="https://" />
            @include('partials.admin.profile-fields')

            <flux:separator :text="__('Nextcloud-Kalender')" />

            <flux:input wire:model="caldav_url" type="url" :label="__('Kalender-Adresse')" placeholder="https://cloud.example.org/remote.php/dav/calendars/benutzer/kalender/">
                <x-slot name="description">
                    {{ __('CalDAV-Adresse aus Nextcloud (Kalender → „…“ → „Interne Adresse kopieren“) oder ein öffentlicher Freigabe-Link (…/apps/calendar/p/…).') }}
                </x-slot>
            </flux:input>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="caldav_username" :label="__('Benutzername')" autocomplete="off" />
                <flux:input wire:model="caldav_password" type="password" :label="__('App-Passwort')" autocomplete="new-password" viewable
                    :placeholder="$editingId ? __('unverändert') : ''" />
            </div>
            <flux:text size="sm">{{ __('Für öffentlich geteilte Kalender bleiben Benutzername und Passwort leer. Für private Kalender bitte in Nextcloud ein App-Passwort erstellen (Einstellungen → Sicherheit).') }}</flux:text>

            <div class="flex flex-wrap items-center gap-3">
                <flux:button size="sm" icon="plug-zap" wire:click="testConnection" wire:loading.attr="disabled" wire:target="testConnection">{{ __('Verbindung testen') }}</flux:button>
                <flux:icon.loading class="size-4" wire:loading wire:target="testConnection" />
            </div>

            @if ($testResult)
                <flux:callout :variant="$testFailed ? 'danger' : 'success'" :icon="$testFailed ? 'x-circle' : 'check-circle'" :heading="$testResult" />
            @endif

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
