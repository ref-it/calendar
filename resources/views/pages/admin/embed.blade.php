<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\SelectsFilters;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\CalendarOptions;
use App\Support\Locale;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('admin.embed.title')] class extends Component {
    use SelectsFilters;

    /** @var list<string> */
    public array $groups = [];

    /** @var list<string> */
    public array $locations = [];

    /** @var list<string> */
    public array $tags = [];

    public string $view = CalendarOptions::EMBED_VIEW;
    public bool $filter = false;
    public bool $header = true;
    public string $theme = 'auto';
    public string $lang = Locale::DEFAULT;
    public int $height = 500;

    /** @return Collection<int, Group> */
    #[Computed]
    public function groupOptions(): Collection
    {
        return CalendarOptions::groups();
    }

    /** @return Collection<int, Location> */
    #[Computed]
    public function locationOptions(): Collection
    {
        return Location::orderBy('name')->get(['id', 'name', 'slug']);
    }

    /** @return Collection<int, Tag> */
    #[Computed]
    public function tagOptions(): Collection
    {
        return Tag::visible()->orderBy('name')->get(['id', 'name', 'slug']);
    }

    #[Computed]
    public function url(): string
    {
        return CalendarOptions::url(route('embed'), [
            'groups' => array_values($this->groups),
            'locations' => array_values($this->locations),
            'tags' => array_values($this->tags),
            'view' => $this->view !== CalendarOptions::EMBED_VIEW ? $this->view : null,
            'filter' => $this->filter ? '1' : null,
            'header' => $this->header ? null : '0',
            'theme' => $this->theme !== 'auto' ? $this->theme : null,
            'lang' => Locale::isSupported($this->lang) && $this->lang !== Locale::DEFAULT ? $this->lang : null,
        ]);
    }

    #[Computed]
    public function snippet(): string
    {
        $height = max(300, min(3000, $this->height));

        return implode("\n", [
            '<iframe src="'.e($this->url).'" data-calendar-embed',
            '        title="'.e(config('app.name')).'" loading="lazy"',
            '        style="width:100%;height:'.$height.'px;border:0"></iframe>',
            '<script src="'.e(asset('embed.js')).'" async></script>',
        ]);
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('admin.embed.title') }}</flux:heading>
        <flux:subheading>{{ __('admin.embed.intro') }}</flux:subheading>
    </div>

    <div class="grid gap-8 xl:grid-cols-[24rem_minmax(0,1fr)]">
        <div class="space-y-6">
            @php($active = collect($this->activeFilters())->groupBy(0))
            @foreach ([
                ['groups', __('common.groups'), __('admin.embed.all_groups'), __('calendar.filter.search_groups'), $this->groupOptions],
                ['locations', __('common.locations'), __('common.all_locations'), __('calendar.filter.search_locations'), $this->locationOptions],
                ['tags', __('common.tags'), __('common.all_tags'), __('calendar.filter.search_tags'), $this->tagOptions],
            ] as [$key, $label, $all, $search, $options])
                @if ($options->isNotEmpty())
                    <div class="flex flex-col gap-2" wire:key="field-{{ $key }}">
                        <flux:label>{{ $label }}</flux:label>
                        @include('partials.filter-dropdown')
                        @if ($active->has($key))
                            <div class="flex flex-wrap gap-2">
                                @foreach ($active[$key] as [, $slug, $name, $color])
                                    @include('partials.filter-pill')
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            @endforeach

            <flux:separator />

            <flux:select wire:model.live="view" :label="__('calendar.view')">
                @foreach (CalendarOptions::VIEWS as $value)
                    <flux:select.option :value="$value">{{ __("calendar.views.{$value}") }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:radio.group wire:model.live="theme" :label="__('common.color_scheme')" variant="segmented">
                <flux:radio value="auto" :label="__('admin.embed.theme_auto')" />
                <flux:radio value="light" :label="__('common.theme_light')" />
                <flux:radio value="dark" :label="__('common.theme_dark')" />
            </flux:radio.group>

            <flux:radio.group wire:model.live="lang" :label="__('common.language')" variant="segmented">
                @foreach (Locale::NAMES as $value => $name)
                    <flux:radio :value="$value" :label="$name" />
                @endforeach
            </flux:radio.group>

            <flux:switch wire:model.live="header" :label="__('admin.embed.show_navigation')" align="left" />
            <flux:switch wire:model.live="filter" :label="__('admin.embed.show_filter')" align="left" />

            <flux:input wire:model.live.debounce.500ms="height" type="number" min="300" max="3000" step="50" :label="__('admin.embed.height')"
                :description="__('admin.embed.height_hint')" />
        </div>

        <div class="min-w-0 space-y-6">
            <flux:field>
                <flux:label>{{ __('admin.embed.code') }}</flux:label>
                <div class="relative" x-data="copyText">
                    <pre class="whitespace-pre-wrap [overflow-wrap:anywhere] rounded-lg bg-zinc-900 p-4 pe-14 text-sm text-zinc-100"><code x-ref="source">{{ $this->snippet }}</code></pre>
                    <div class="absolute end-2 top-2">
                        <flux:button size="sm" variant="subtle" class="!text-zinc-200" :tooltip="__('common.copy')"
                            x-on:click="copy()">
                            <flux:icon.clipboard x-show="!copied" variant="mini" />
                            <flux:icon.check x-show="copied" x-cloak variant="mini" />
                        </flux:button>
                    </div>
                </div>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('admin.embed.link') }}</flux:label>
                <flux:input :value="$this->url" readonly copyable />
            </flux:field>

            <div class="space-y-2">
                <flux:label>{{ __('admin.embed.preview') }}</flux:label>
                <iframe wire:key="{{ md5($this->url) }}" src="{{ $this->url }}" title="{{ __('admin.embed.preview') }}"
                    class="w-full rounded-xl border border-zinc-200 dark:border-zinc-700"
                    style="height: {{ max(300, min(3000, $height)) }}px"></iframe>
            </div>
        </div>
    </div>
</div>
