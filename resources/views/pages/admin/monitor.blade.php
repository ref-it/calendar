<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Canteen;
use App\Models\Group;
use App\Models\Location;
use App\Models\Monitor;
use App\Models\Slide;
use App\Models\Tag;
use App\Services\Monitors\DwdStations;
use App\Support\Locale;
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

    /** Felder, die nicht in den Grundeinstellungen stehen (für den Sprung zum fehlerhaften Tab) */
    private const FIELDS = [
        'contents' => ['slides'],
        'events' => ['event_days', 'event_limit', 'group_ids', 'location_ids', 'tag_ids'],
        'bar' => ['bar_group_ids', 'bar_location_ids', 'closed_messages'],
        'weather' => ['dwd_station_id', 'nina_ars'],
        'canteen' => ['canteen_ids'],
        'media' => ['media_ids'],
    ];

    #[Locked]
    public ?int $monitorId = null;

    #[Url(except: 'settings')]
    public string $tab = 'settings';

    public string $name = '';
    /** @var list<string> */
    public array $slides = ['events'];
    /**
     * Alle Inhalte in ihrer Reihenfolge, auch die nicht ausgewählten.
     *
     * @var list<string>
     */
    #[Locked]
    public array $slideOrder = Monitor::SLIDES;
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

    public function mount(?int $monitor = null): void
    {
        $this->monitorId = $monitor;
        $this->tab = array_key_exists($this->tab, self::FIELDS) ? $this->tab : 'settings';

        if ($this->monitor !== null) {
            $this->fillFrom($this->monitor);

            return;
        }

        abort_unless($this->user()->isAdmin() || $this->user()->oidcGroups() !== [], 403);
        $this->fillOidcGroups(null, exists: false);
        $this->closed_messages = implode("\n", Monitor::defaultClosedMessages($this->locale));
    }

    public function rendering(View $view): void
    {
        $view->title($this->monitor->name ?? __('admin.monitors.create'));
    }

    #[Computed]
    public function monitor(): ?Monitor
    {
        return $this->monitorId === null ? null : Monitor::manageableBy($this->user())->with(['canteens', 'mediaSlides'])->findOrFail($this->monitorId);
    }

    private function fillFrom(Monitor $monitor): void
    {
        $this->fillOidcGroups($monitor->oidc_groups, exists: true);
        $this->name = $monitor->name;
        $this->slides = array_values(array_intersect($monitor->slides, Monitor::SLIDES));
        $this->slideOrder = array_values(array_unique([...$this->slides, ...Monitor::SLIDES]));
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

    public function updatingLocale(string $locale): void
    {
        if (array_key_exists($locale, Locale::NAMES) && $this->closed_messages === implode("\n", Monitor::defaultClosedMessages($this->locale))) {
            $this->closed_messages = implode("\n", Monitor::defaultClosedMessages($locale));
        }
    }

    public function reorderSlide(string $slide, int $position): void
    {
        if (in_array($slide, $this->slideOrder, true)) {
            $order = array_values(array_diff($this->slideOrder, [$slide]));
            array_splice($order, max(0, $position), 0, [$slide]);
            $this->slideOrder = array_values($order);
        }
    }

    public function moveSlide(string $slide, int $offset): void
    {
        $this->reorderSlide($slide, (int) array_search($slide, $this->slideOrder, true) + $offset);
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
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->tab = $this->tabWithErrors(array_keys($e->errors()));

            throw $e;
        }

        $ids = fn (array $values) => $values === [] ? null : array_map('intval', $values);

        $monitor = $this->monitor ?? new Monitor;
        $monitor->fill([
            'name' => $this->name,
            'oidc_groups' => $this->resolveOidcGroups($monitor->oidc_groups),
            'slides' => array_values(array_intersect($this->slideOrder, $this->slides)),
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

        Flux::toast(text: __('admin.monitors.saved', ['name' => $monitor->name]), variant: 'success');

        if ($this->monitorId === null) {
            $this->redirectRoute('admin.monitors.edit', ['monitor' => $monitor->id, 'tab' => $this->tab], navigate: true);

            return;
        }

        unset($this->monitor);
        $this->fillFrom($this->monitor);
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

        if (array_diff($fields, ...array_values(self::FIELDS)) !== []) {
            array_unshift($tabs, 'settings');
        }

        return in_array($this->tab, $tabs, true) ? $this->tab : $tabs[0];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <flux:heading size="xl" level="1" class="min-w-0 [overflow-wrap:anywhere]">{{ $this->monitor->name ?? __('admin.monitors.create') }}</flux:heading>
        @if ($this->monitor)
            <flux:button :href="$this->monitor->url()" icon="external-link" target="_blank">{{ __('admin.monitors.open') }}</flux:button>
        @endif
    </div>

    @include('partials.admin.tabs', [
        'tabs' => [
            'settings' => __('admin.monitors.settings'),
            'contents' => __('admin.monitors.contents'),
            'events' => __('common.events'),
            'bar' => __('common.bar'),
            'weather' => __('admin.monitors.weather_and_warnings'),
            'canteen' => __('common.canteen'),
            'media' => __('admin.slides.title'),
        ],
    ])

    <form wire:submit="save" wire:key="tab-{{ $tab }}" class="space-y-6">
        @if (in_array($tab, ['events', 'bar'], true))
            @php($groups = Group::query()->ordered()->orderBy('name')->get(['id', 'name']))
            @php($locations = Location::query()->orderBy('name')->get(['id', 'name']))
        @endif

        @if ($tab === 'contents')
            <flux:checkbox.group wire:model="slides" :label="__('admin.monitors.contents')" :description="__('admin.monitors.contents_hint')">
                <div wire:sort="reorderSlide" class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                    @foreach ($slideOrder as $key)
                        <div wire:key="slide-{{ $key }}" wire:sort:item="{{ $key }}" class="flex items-center gap-3 px-3 py-2">
                            <span wire:sort:handle class="flex cursor-grab touch-none items-center text-zinc-400 hover:text-zinc-600 active:cursor-grabbing dark:hover:text-zinc-200" title="{{ __('common.drag') }}">
                                <flux:icon name="grip-vertical" class="size-5" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <flux:checkbox :value="$key" :label="__('admin.monitors.slides.'.$key)" />
                            </div>
                            <flux:button size="sm" variant="ghost" icon="arrow-up" wire:click="moveSlide('{{ $key }}', -1)" :disabled="$loop->first" :aria-label="__('common.move_up')" />
                            <flux:button size="sm" variant="ghost" icon="arrow-down" wire:click="moveSlide('{{ $key }}', 1)" :disabled="$loop->last" :aria-label="__('common.move_down')" />
                        </div>
                    @endforeach
                </div>
            </flux:checkbox.group>
        @elseif ($tab === 'events')
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="event_days" type="number" min="1" max="365" :label="__('admin.monitors.event_days')" />
                <flux:input wire:model="event_limit" type="number" min="1" max="50" :label="__('admin.monitors.event_limit')" />
            </div>

            <flux:text size="sm">{{ __('admin.monitors.events_hint') }}</flux:text>

            <div class="space-y-4">
                @foreach ([
                    'group_ids' => [__('common.groups'), $groups],
                    'location_ids' => [__('common.locations'), $locations],
                    'tag_ids' => [__('common.tags'), Tag::query()->orderBy('name')->get(['id', 'name'])],
                ] as $field => [$label, $options])
                    <flux:checkbox.group wire:model="{{ $field }}" :label="$label">
                        <div class="grid max-h-64 items-start gap-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 sm:grid-cols-2 xl:grid-cols-3 dark:border-zinc-600">
                            @forelse ($options as $option)
                                <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                            @empty
                                <flux:text size="sm">—</flux:text>
                            @endforelse
                        </div>
                    </flux:checkbox.group>
                @endforeach
            </div>
        @elseif ($tab === 'bar')
            <flux:text size="sm">{{ __('admin.monitors.bar_hint') }}</flux:text>

            <div class="space-y-4">
                @foreach ([
                    'bar_group_ids' => [__('common.groups'), $groups],
                    'bar_location_ids' => [__('common.locations'), $locations],
                ] as $field => [$label, $options])
                    <flux:checkbox.group wire:model="{{ $field }}" :label="$label">
                        <div class="grid max-h-64 items-start gap-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 sm:grid-cols-2 xl:grid-cols-3 dark:border-zinc-600">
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
        @elseif ($tab === 'weather')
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

            <flux:input wire:model="nina_ars" :label="__('admin.monitors.nina_ars')" placeholder="160700000000" maxlength="12"
                :description:trailing="__('admin.monitors.nina_ars_hint')" />
        @elseif ($tab === 'canteen')
            @php($canteens = Canteen::query()->orderBy('name')->get(['id', 'name']))
            @if ($canteens->isEmpty())
                <flux:callout icon="info" :heading="__('admin.monitors.no_canteens')" />
                @can('admin')
                    <flux:button size="sm" icon="utensils" :href="route('admin.canteens')" wire:navigate>{{ __('admin.monitors.manage_canteens') }}</flux:button>
                @endcan
            @else
                <flux:checkbox.group wire:model="canteen_ids" :aria-label="__('common.canteen')">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($canteens as $canteen)
                            <flux:checkbox :value="(string) $canteen->id" :label="$canteen->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif
        @elseif ($tab === 'media')
            @php($media = Slide::query()->manageableBy(auth()->user())->orderBy('name')->get(['id', 'name', 'type']))
            @if ($media->isEmpty())
                <flux:callout icon="info" :heading="__('admin.slides.empty')" />
                <flux:button size="sm" icon="images" :href="route('admin.slides')" wire:navigate>{{ __('admin.monitors.manage_media') }}</flux:button>
            @else
                <flux:checkbox.group wire:model="media_ids" :aria-label="__('admin.slides.title')">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($media as $item)
                            <flux:checkbox :value="(string) $item->id" :label="$item->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif
        @else
            <flux:input wire:model="name" :label="__('common.name')" :placeholder="__('admin.monitors.name_example')" required />

            <div class="grid items-start gap-4 sm:grid-cols-3">
                <flux:select wire:model="theme" :label="__('common.color_scheme')">
                    @foreach (Monitor::THEMES as $key)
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

            @if ($this->monitor)
                <flux:input :value="$this->monitor->url()" readonly copyable :label="__('admin.monitors.address')"
                    :description:trailing="__('admin.monitors.address_hint')" />
            @endif
        @endif

        <div class="flex">
            <flux:button type="submit" variant="primary" icon="save" class="ms-auto">{{ __('common.save') }}</flux:button>
        </div>
    </form>
</div>
