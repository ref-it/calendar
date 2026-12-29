<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Livewire\Concerns\EditsProfile;
use App\Livewire\Concerns\SyncsGroups;
use App\Models\Group;
use App\Services\CalDav\CalDavClient;
use App\Services\CalDav\CalDavException;
use App\Services\CalendarSync;
use App\Support\CalendarType;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    use AssignsOidcGroups;
    use EditsProfile;
    use SyncsGroups;

    /** Felder je Tab (für den Sprung zum fehlerhaften Tab) */
    private const FIELDS = [
        'details' => ['name', 'slug', 'color', 'is_public', 'oidc_groups'],
        'profile' => ['description', 'url', 'logo', 'social_links'],
        'calendar' => ['calendar_type', 'caldav_url', 'caldav_username', 'caldav_password', 'lara_urls'],
    ];

    #[Locked]
    public ?int $groupId = null;

    #[Url(except: 'details')]
    public string $tab = 'details';

    public string $name = '';
    public string $slug = '';
    public string $description = '';
    public string $url = '';
    public string $color = '#2563eb';
    public string $calendar_type = 'caldav';
    public string $caldav_url = '';
    public string $caldav_username = '';
    public string $caldav_password = '';
    /** @var list<string> */
    public array $lara_urls = [''];
    public bool $is_public = true;

    public ?string $testResult = null;
    public bool $testFailed = false;

    public function mount(?int $group = null): void
    {
        $this->groupId = $group;
        $this->tab = array_key_exists($this->tab, self::FIELDS) ? $this->tab : 'details';

        if ($this->group !== null) {
            $this->fillFrom($this->group);
        }
    }

    public function rendering(View $view): void
    {
        $view->title($this->group->name ?? __('admin.groups.create'));
    }

    #[Computed]
    public function group(): ?Group
    {
        return $this->groupId === null ? null : Group::findOrFail($this->groupId);
    }

    private function fillFrom(Group $group): void
    {
        $this->resetProfile();
        $this->fillProfile($group);
        $this->fillOidcGroups($group->oidc_groups, exists: true);
        $this->name = $group->name;
        $this->slug = $group->slug;
        $this->description = (string) $group->description;
        $this->url = (string) $group->url;
        $this->color = $group->color;
        $this->calendar_type = $group->calendar_type->value;
        $this->caldav_url = (string) $group->caldav_url;
        $this->caldav_username = (string) $group->caldav_username;
        $this->caldav_password = '';
        $this->lara_urls = $group->lara_urls ?: [''];
        $this->is_public = $group->is_public;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash:ascii', Rule::unique('groups', 'slug')->ignore($this->groupId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'calendar_type' => ['required', Rule::enum(CalendarType::class)],
            'caldav_url' => ['nullable', 'url:http,https', 'max:2048'],
            'caldav_username' => ['nullable', 'string', 'max:255'],
            'caldav_password' => ['nullable', 'string', 'max:255'],
            'lara_urls' => ['array', 'max:20'],
            'lara_urls.*' => ['nullable', 'url:http,https', 'max:2048', 'distinct'],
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
            'name' => __('common.name'),
            'slug' => __('common.slug'),
            'color' => __('admin.groups.color'),
            'calendar_type' => __('admin.groups.calendar_type'),
            'caldav_url' => __('admin.groups.caldav_url'),
            'caldav_username' => __('admin.groups.caldav_username'),
            'caldav_password' => __('admin.groups.caldav_password'),
            'lara_urls.*' => __('admin.groups.caldav_url'),
            'url' => __('common.website'),
            'oidc_groups' => __('admin.oidc.groups'),
            ...$this->profileAttributes(),
        ];
    }

    public function save(): void
    {
        $this->authorize('admin');

        // Felder der nicht gewählten Quelle sind ausgeblendet und werden verworfen.
        if ($this->calendar_type === CalendarType::Lara->value) {
            $this->reset(['caldav_url', 'caldav_username', 'caldav_password']);
        } else {
            $this->reset('lara_urls');
        }

        try {
            $data = $this->validate();
        } catch (ValidationException $e) {
            $this->tab = $this->tabWithErrors(array_keys($e->errors()));

            throw $e;
        }

        unset($data['logo'], $data['social_links']);

        $group = $this->group ?? new Group;

        foreach (['description', 'url', 'caldav_url', 'caldav_username'] as $field) {
            $data[$field] = filled($data[$field]) ? $data[$field] : null;
        }

        $data['caldav_url'] = $data['caldav_url'] === null ? null : CalDavClient::normalizeUrl($data['caldav_url']);
        $data['lara_urls'] = $this->filledLaraUrls() ?: null;
        $data['slug'] = $data['slug'] ?: Group::uniqueSlug($data['name'], $this->groupId);
        $data['oidc_groups'] = $this->resolveOidcGroups($group->oidc_groups);

        // Ein leeres Passwortfeld behält das gespeicherte Passwort.
        if ($this->calendar_type === CalendarType::Lara->value) {
            $data['caldav_password'] = null;
        } elseif (blank($data['caldav_password'])) {
            unset($data['caldav_password']);
        }

        $group->fill($data);

        if (! $group->exists) {
            $group->sort_order = (int) Group::max('sort_order') + 1;
        }

        $this->applyProfile($group);
        $group->save();
        $calendarChanged = $group->wasRecentlyCreated || $group->wasChanged(['calendar_type', 'caldav_url', 'lara_urls']);

        Flux::toast(text: __('admin.groups.saved', ['name' => $group->name]), variant: 'success');

        if ($group->hasCalendar() && $calendarChanged) {
            $this->syncGroup($group->id);
        }

        if ($this->groupId === null) {
            $this->redirectRoute('admin.groups.edit', ['group' => $group->id, 'tab' => $this->tab], navigate: true);

            return;
        }

        unset($this->group);
        $this->reset(['testResult', 'testFailed']);
        $this->fillFrom($this->group);
    }

    /**
     * Der offene Tab, falls dort etwas fehlt, sonst der erste mit Fehlern.
     *
     * @param  list<string>  $keys
     */
    private function tabWithErrors(array $keys): string
    {
        $fields = array_map(fn (string $key) => Str::before($key, '.'), $keys);
        $tabs = array_keys(array_filter(self::FIELDS, fn (array $names) => array_intersect($names, $fields) !== []));

        return in_array($this->tab, $tabs, true) ? $this->tab : $tabs[0] ?? 'details';
    }

    public function testConnection(CalendarSync $sync): void
    {
        $this->validateOnly('calendar_type');
        $this->validateOnly($this->calendar_type === CalendarType::Lara->value ? 'lara_urls.*' : 'caldav_url');
        $this->testResult = null;

        $group = $this->group ?? new Group;
        $group->calendar_type = CalendarType::from($this->calendar_type);
        $group->lara_urls = $this->filledLaraUrls();
        $group->caldav_url = $this->caldav_url;
        $group->caldav_username = $this->caldav_username ?: null;

        if (filled($this->caldav_password)) {
            $group->caldav_password = $this->caldav_password;
        }

        try {
            $this->testResult = $sync->test($group);
            $this->testFailed = false;
        } catch (CalDavException $e) {
            $this->testResult = $e->getMessage();
            $this->testFailed = true;
        }
    }

    public function updatedCalendarType(): void
    {
        $this->reset(['testResult', 'testFailed']);
        $this->resetValidation();
    }

    public function addLaraUrl(): void
    {
        $this->lara_urls[] = '';
    }

    public function removeLaraUrl(int $index): void
    {
        unset($this->lara_urls[$index]);
        $this->lara_urls = array_values($this->lara_urls) ?: [''];
        $this->resetValidation();
    }

    /**
     * @return list<string>
     */
    private function filledLaraUrls(): array
    {
        return array_values(array_filter(array_map(trim(...), $this->lara_urls)));
    }
}; ?>

<div class="space-y-6">
    <flux:heading size="xl" level="1" class="[overflow-wrap:anywhere]">{{ $this->group->name ?? __('admin.groups.create') }}</flux:heading>

    @include('partials.admin.tabs', [
        'tabs' => [
            'details' => __('admin.events.details'),
            'profile' => __('admin.profile.public_page'),
            'calendar' => __('common.calendar'),
        ],
    ])

    <form wire:submit="save" wire:key="tab-{{ $tab }}" class="space-y-6">
        @if ($tab === 'profile')
            <flux:textarea wire:model="description" :label="__('common.description')" rows="4" />
            <flux:input wire:model="url" type="url" :label="__('common.website')" placeholder="https://" />
            @include('partials.admin.profile-fields')
        @elseif ($tab === 'calendar')
            <flux:radio.group wire:model.live="calendar_type" :label="__('admin.groups.calendar_type')" variant="segmented">
                @foreach (CalendarType::cases() as $type)
                    <flux:radio :value="$type->value" :label="$type->label()" />
                @endforeach
            </flux:radio.group>

            @if ($calendar_type === CalendarType::Lara->value)
                <flux:fieldset wire:key="lara-urls">
                    <flux:legend>{{ __('admin.groups.lara_urls') }}</flux:legend>
                    <div class="space-y-3">
                        @foreach ($lara_urls as $index => $laraUrl)
                            <div wire:key="lara-url-{{ $index }}" @if (! $loop->first && $laraUrl === '') x-data x-init="$el.querySelector('input').focus()" @endif>
                                <div class="flex gap-2">
                                    <flux:input wire:model="lara_urls.{{ $index }}" type="url" :aria-label="__('admin.groups.lara_url_number', ['number' => $loop->iteration])" placeholder="https://lara.example.org/api/events/sektion" />
                                    @if (count($lara_urls) > 1)
                                        <flux:button variant="ghost" icon="x" wire:click="removeLaraUrl({{ $index }})" :tooltip="__('admin.groups.remove_lara_url')" :aria-label="__('admin.groups.remove_lara_url')" class="text-zinc-400!" />
                                    @endif
                                </div>
                                <flux:error name="lara_urls.{{ $index }}" />
                            </div>
                        @endforeach
                    </div>
                    <flux:text size="sm" class="mt-3">{{ __('admin.groups.lara_url_hint') }}</flux:text>
                    <flux:button size="sm" icon="plus" wire:click="addLaraUrl" class="mt-3">{{ __('admin.groups.add_lara_url') }}</flux:button>
                </flux:fieldset>
            @else
                <flux:input wire:key="caldav-url" wire:model="caldav_url" type="url" :label="__('admin.groups.caldav_url')" placeholder="https://cloud.example.org/remote.php/dav/calendars/benutzer/kalender/"
                    :description:trailing="__('admin.groups.caldav_url_hint')" />

                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <flux:input wire:model="caldav_username" :label="__('admin.groups.caldav_username')" autocomplete="off" />
                    <flux:input wire:model="caldav_password" type="password" :label="__('admin.groups.caldav_password')" autocomplete="new-password" viewable
                        :placeholder="$groupId ? __('admin.groups.unchanged') : ''" />
                </div>
                <flux:text size="sm">{{ __('admin.groups.caldav_hint') }}</flux:text>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <flux:button size="sm" icon="plug-zap" wire:click="testConnection" wire:loading.attr="disabled" wire:target="testConnection">{{ __('admin.groups.test') }}</flux:button>
                <flux:icon.loading class="size-4" wire:loading wire:target="testConnection" />
            </div>

            @if ($testResult)
                <flux:callout :variant="$testFailed ? 'danger' : 'success'" :icon="$testFailed ? 'x-circle' : 'check-circle'" :heading="$testResult" />
            @endif

            @if ($this->group?->last_sync_error)
                <flux:callout variant="danger" icon="triangle-exclamation-point" :heading="__('admin.sync.failed', ['name' => $this->group->name])" :text="$this->group->last_sync_error" class="whitespace-pre-line" />
            @elseif ($this->group?->last_synced_at)
                <flux:text size="sm">{{ __('admin.groups.last_sync') }}: {{ $this->group->last_synced_at->isoFormat('LLL') }}</flux:text>
            @endif
        @else
            <div class="grid items-start gap-4 sm:grid-cols-[1fr_auto]">
                <flux:input wire:model="name" :label="__('common.name')" required />
                <flux:field>
                    <flux:label>{{ __('admin.groups.color') }}</flux:label>
                    <input type="color" wire:model="color" class="h-10 w-16 cursor-pointer rounded-lg border border-zinc-200 bg-white p-1 dark:border-zinc-600 dark:bg-zinc-700" />
                    <flux:error name="color" />
                </flux:field>
            </div>

            <flux:input wire:model="slug" :label="__('common.slug_url')" :placeholder="__('common.automatic')" :description:trailing="__('admin.groups.slug_hint')" />

            <flux:switch wire:model="is_public" :label="__('admin.groups.show_public')" align="left" />

            @include('partials.admin.oidc-groups', ['description' => __('admin.groups.oidc_hint')])
        @endif

        <div class="flex">
            <flux:button type="submit" variant="primary" icon="save" class="ms-auto">{{ __('common.save') }}</flux:button>
        </div>
    </form>
</div>
