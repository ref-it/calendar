<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Canteen;
use App\Models\Group;
use App\Models\Location;
use App\Models\Monitor;
use App\Models\Slide;
use App\Models\Tag;
use App\Support\Locale;
use App\Services\Monitors\DwdStations;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('common.monitors')] class extends Component {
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
        if (array_key_exists($locale, Locale::NAMES) && $this->closed_messages === implode("\n", Monitor::defaultClosedMessages($this->locale))) {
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
            'slides.*' => [Rule::in(Monitor::SLIDES)],
            'slide_duration' => ['integer', 'min:3', 'max:300'],
            'theme' => [Rule::in(Monitor::THEMES)],
            'locale' => [Rule::in(array_keys(Locale::NAMES))],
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
            'name' => __('common.name'),
            'oidc_groups' => __('admin.oidc.groups'),
            'oidc_group_choices' => __('admin.oidc.managed_by'),
            'slides' => __('admin.monitors.contents'),
            'slide_duration' => __('admin.slides.duration_label'),
            'event_days' => __('admin.monitors.period'),
            'event_limit' => __('admin.monitors.count'),
            'nina_ars' => __('admin.monitors.regional_key'),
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
        Flux::toast(text: __('admin.monitors.saved', ['name' => $monitor->name]), variant: 'success');
        $this->resetForm();
    }

    public function regenerate(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->notify();
        $monitor->token = Monitor::newToken();
        $monitor->saveQuietly();

        Flux::modal('regenerate-monitor-'.$id)->close();
        Flux::toast(text: __('admin.monitors.address_renewed', ['name' => $monitor->name]));
    }

    public function delete(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->delete();

        Flux::modal('delete-monitor-'.$id)->close();
        Flux::toast(text: __('admin.monitors.deleted', ['name' => $monitor->name]));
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
            <flux:heading size="xl" level="1">{{ __('common.monitors') }}</flux:heading>
            <flux:subheading>{{ __('admin.monitors.intro') }}</flux:subheading>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->oidcGroups() !== [])
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('admin.monitors.create') }}</flux:button>
        @endif
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('admin.monitors.monitor') }}</flux:table.column>
            <flux:table.column>{{ __('admin.monitors.contents') }}</flux:table.column>
            <flux:table.column>{{ __('admin.monitors.last_seen') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->monitors as $monitor)
                <flux:table.row :key="$monitor->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-800 dark:text-white">{{ $monitor->name }}</div>
                        <div class="text-xs text-zinc-500">{{ __("common.theme_{$monitor->theme}") }}, {{ Locale::NAMES[$monitor->locale] ?? $monitor->locale }}, {{ trans_choice('admin.monitors.seconds_per_slide', $monitor->slide_duration) }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex max-w-xl flex-wrap gap-1">
                            @foreach ($monitor->slides as $slide)
                                <flux:badge size="sm">{{ __("admin.monitors.slides.{$slide}") }}</flux:badge>
                            @endforeach
                            @if ($monitor->nina_ars)
                                <flux:badge size="sm" color="amber" icon="triangle-exclamation-point">{{ __('admin.monitors.warnings') }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($monitor->last_seen_at && $monitor->last_seen_at->gt(now()->subMinutes(10)))
                            <flux:badge size="sm" color="green" icon="monitor">{{ __('admin.monitors.online') }}</flux:badge>
                        @elseif ($monitor->last_seen_at)
                            <span title="{{ $monitor->last_seen_at->isoFormat('LLL') }}">{{ $monitor->last_seen_at->diffForHumans() }}</span>
                        @else
                            <flux:text>{{ __('admin.monitors.never_seen') }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $monitor->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $monitor->id }})">{{ __('common.edit') }}</flux:menu.item>
                                <flux:menu.item icon="external-link" :href="$monitor->url()" target="_blank">{{ __('admin.monitors.open') }}</flux:menu.item>
                                <flux:modal.trigger :name="'regenerate-monitor-'.$monitor->id">
                                    <flux:menu.item icon="refresh-cw">{{ __('admin.monitors.renew') }}</flux:menu.item>
                                </flux:modal.trigger>
                                <flux:modal.trigger :name="'delete-monitor-'.$monitor->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'regenerate-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('admin.monitors.renew_heading') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('admin.monitors.renew_text', ['name' => $monitor->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="primary" icon="refresh-cw" wire:click="regenerate({{ $monitor->id }})">{{ __('admin.monitors.renew_confirm') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>

                        <flux:modal :name="'delete-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('admin.monitors.delete_heading') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('admin.monitors.delete_text', ['name' => $monitor->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $monitor->id }})">{{ __('common.delete') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center">
                        <flux:text>{{ __('admin.monitors.empty') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="monitor-form" class="w-full md:w-[44rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('admin.monitors.edit') : __('admin.monitors.create') }}</flux:heading>

            @if ($editingId)
                <flux:input :value="\App\Models\Monitor::manageableBy(auth()->user())->find($editingId)?->url()" readonly copyable :label="__('admin.monitors.address')"
                    :description:trailing="__('admin.monitors.address_hint')" />
            @endif

            <flux:input wire:model="name" :label="__('common.name')" :placeholder="__('admin.monitors.name_example')" required />

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:select wire:model="theme" :label="__('common.color_scheme')">
                    @foreach (\App\Models\Monitor::THEMES as $key)
                        <flux:select.option :value="$key">{{ __("common.theme_{$key}") }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="locale" :label="__('common.language')">
                    @foreach (Locale::NAMES as $key => $label)
                        <flux:select.option :value="$key">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="slide_duration" type="number" min="3" max="300" :label="__('admin.monitors.slide_duration')" />
            </div>

            @include('partials.admin.oidc-groups')

            <flux:checkbox.group wire:model="slides" :label="__('admin.monitors.contents')">
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Models\Monitor::SLIDES as $key)
                        <flux:checkbox :value="$key" :label="__('admin.monitors.slides.'.$key)" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <flux:separator :text="__('common.events')" />

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="event_days" type="number" min="1" max="365" :label="__('admin.monitors.event_days')" />
                <flux:input wire:model="event_limit" type="number" min="1" max="50" :label="__('admin.monitors.event_limit')" />
            </div>

            <flux:text size="sm">{{ __('admin.monitors.events_hint') }}</flux:text>

            @php($groups = Group::query()->ordered()->orderBy('name')->get(['id', 'name']))
            @php($locations = Location::query()->orderBy('name')->get(['id', 'name']))
            <div class="space-y-4">
                @foreach ([
                    'group_ids' => [__('common.groups'), $groups],
                    'location_ids' => [__('common.locations'), $locations],
                    'tag_ids' => [__('common.tags'), Tag::query()->orderBy('name')->get(['id', 'name'])],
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

            <flux:separator :text="__('common.bar')" />

            <flux:text size="sm">{{ __('admin.monitors.bar_hint') }}</flux:text>

            <div class="space-y-4">
                @foreach ([
                    'bar_group_ids' => [__('common.groups'), $groups],
                    'bar_location_ids' => [__('common.locations'), $locations],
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

            <flux:textarea wire:model="closed_messages" rows="6" :label="__('admin.monitors.closed_messages')"
                :description:trailing="__('admin.monitors.closed_messages_hint')" />

            <flux:separator :text="__('admin.monitors.weather')" />

            <flux:field>
                <flux:label>{{ __('admin.monitors.station') }}</flux:label>
                @if ($this->stationName)
                    <div class="flex items-center gap-2">
                        <flux:badge icon="sun">{{ $this->stationName }} ({{ $dwd_station_id }})</flux:badge>
                        <flux:button size="sm" variant="subtle" icon="x" wire:click="clearStation" :aria-label="__('admin.monitors.remove_station')" />
                    </div>
                @endif
                <flux:input wire:model.live.debounce.300ms="stationSearch" icon="magnifying-glass" :placeholder="__('admin.monitors.search_station')" />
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

            <flux:separator :text="__('common.canteen')" />

            @php($canteens = Canteen::query()->orderBy('name')->get(['id', 'name']))
            @if ($canteens->isEmpty())
                <flux:text size="sm">
                    {{ __('admin.monitors.no_canteens') }}
                    @can('admin')
                        <flux:link :href="route('admin.canteens')" wire:navigate>{{ __('admin.monitors.manage_canteens') }}</flux:link>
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

            <flux:separator :text="__('admin.slides.title')" />

            @php($media = Slide::query()->manageableBy(auth()->user())->orderBy('name')->get(['id', 'name', 'type']))
            @if ($media->isEmpty())
                <flux:text size="sm">{{ __('admin.slides.empty') }} <flux:link :href="route('admin.slides')" wire:navigate>{{ __('admin.monitors.manage_media') }}</flux:link></flux:text>
            @else
                <flux:checkbox.group wire:model="media_ids">
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($media as $item)
                            <flux:checkbox :value="(string) $item->id" :label="$item->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif

            <flux:separator :text="__('admin.monitors.warnings')" />

            <flux:input wire:model="nina_ars" :label="__('admin.monitors.nina_ars')" placeholder="160700000000" maxlength="12">
                <x-slot name="description">
                    {{ __('admin.monitors.nina_ars_hint') }}
                </x-slot>
            </flux:input>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
