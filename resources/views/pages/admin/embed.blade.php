<?php

use App\Livewire\Concerns\SelectsFilters;
use App\Models\Group;
use App\Models\Location;
use App\Models\Tag;
use App\Support\CalendarOptions;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Einbetten')] class extends Component {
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
        <flux:heading size="xl" level="1">{{ __('Einbetten') }}</flux:heading>
        <flux:subheading>{{ __('Erzeugen Sie einen Code, um den Kalender auf einer anderen Website einzubinden.') }}</flux:subheading>
    </div>

    <div class="grid gap-8 xl:grid-cols-[24rem_minmax(0,1fr)]">
        <div class="space-y-6">
            @php($active = collect($this->activeFilters())->groupBy(0))
            @foreach ([
                ['groups', __('Gruppen'), __('Alle öffentlichen Gruppen'), __('Gruppen filtern'), $this->groupOptions],
                ['locations', __('Orte'), __('Alle Orte'), __('Orte filtern'), $this->locationOptions],
                ['tags', __('Tags'), __('Alle Tags'), __('Tags filtern'), $this->tagOptions],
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

            <flux:select wire:model.live="view" :label="__('Ansicht')">
                @foreach (CalendarOptions::VIEWS as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:radio.group wire:model.live="theme" :label="__('Farbschema')" variant="segmented">
                <flux:radio value="auto" :label="__('Automatisch')" />
                <flux:radio value="light" :label="__('Hell')" />
                <flux:radio value="dark" :label="__('Dunkel')" />
            </flux:radio.group>

            <flux:switch wire:model.live="header" :label="__('Navigation anzeigen')" align="left" />
            <flux:switch wire:model.live="filter" :label="__('Filter für Besucher anzeigen')" align="left" />

            <flux:input wire:model.live.debounce.500ms="height" type="number" min="300" max="3000" step="50" :label="__('Höhe in Pixeln')"
                :description="__('Mit dem eingebundenen Skript passt sich die Höhe automatisch an.')" />
        </div>

        <div class="min-w-0 space-y-6">
            <flux:field>
                <flux:label>{{ __('Code zum Einbinden') }}</flux:label>
                <div class="relative" x-data="copyText">
                    <pre class="whitespace-pre-wrap [overflow-wrap:anywhere] rounded-lg bg-zinc-900 p-4 pe-14 text-sm text-zinc-100"><code x-ref="source">{{ $this->snippet }}</code></pre>
                    <div class="absolute end-2 top-2">
                        <flux:button size="sm" variant="subtle" class="!text-zinc-200" :tooltip="__('Kopieren')"
                            x-on:click="copy()">
                            <flux:icon.clipboard x-show="!copied" variant="mini" />
                            <flux:icon.check x-show="copied" x-cloak variant="mini" />
                        </flux:button>
                    </div>
                </div>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Direkter Link') }}</flux:label>
                <flux:input :value="$this->url" readonly copyable />
            </flux:field>

            <div class="space-y-2">
                <flux:label>{{ __('Vorschau') }}</flux:label>
                <iframe wire:key="{{ md5($this->url) }}" src="{{ $this->url }}" title="{{ __('Vorschau') }}"
                    class="w-full rounded-xl border border-zinc-200 dark:border-zinc-700"
                    style="height: {{ max(300, min(3000, $height)) }}px"></iframe>
            </div>
        </div>
    </div>
</div>
