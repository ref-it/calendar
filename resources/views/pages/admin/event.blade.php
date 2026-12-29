<?php

use App\Models\Event;
use App\Models\HappyHour;
use App\Models\Menu;
use App\Models\Monitor;
use App\Models\User;
use App\Support\EventSchedule;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * Bar-Einstellungen einer Veranstaltung. Titel, Zeit und Ort kommen aus
 * Nextcloud und werden nur angezeigt.
 */
new class extends Component {
    public const TABS = ['details', 'happy-hours', 'menus', 'closing'];

    #[Locked]
    public int $eventId;

    #[Url(except: 'details')]
    public string $tab = 'details';

    /** @var list<array{id: int|null, drink: string, price: string, info: string, day: string, from: string, to: string}> */
    public array $happyHours = [];

    /** @var list<string> */
    public array $menuIds = [];

    public bool $lastRound = false;

    public bool $closing = false;

    public function mount(int $event): void
    {
        $this->eventId = $event;
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : self::TABS[0];
        $this->menuIds = $this->event->menus()->pluck('menus.id')->map(fn ($id) => (string) $id)->all();
        $this->lastRound = $this->event->last_round;
        $this->closing = $this->event->closing;
        $this->fillHappyHours();
    }

    public function rendering(View $view): void
    {
        $view->title($this->event->title);
    }

    #[Computed]
    public function event(): Event
    {
        return Event::manageableBy($this->user())->with(['group', 'location', 'tags'])->findOrFail($this->eventId);
    }

    /** @return Collection<int, Menu> */
    #[Computed]
    public function menus(): Collection
    {
        return Menu::query()->manageableBy($this->user())->orderBy('name')->get(['id', 'name', 'icon']);
    }

    /**
     * Tage der Veranstaltung und bereits gespeicherte außerhalb davon (nach einer Verschiebung).
     *
     * @return list<string>
     */
    #[Computed]
    public function days(): array
    {
        return collect($this->schedule()->days())->merge(array_column($this->happyHours, 'day'))->filter()->unique()->sort()->values()->all();
    }

    public function addHappyHour(): void
    {
        $last = $this->happyHours === [] ? null : $this->happyHours[array_key_last($this->happyHours)];
        $from = ($last['to'] ?? '') ?: ($this->event->all_day ? '18:00' : $this->event->starts_at->format('H:i'));

        $this->happyHours[] = [
            'id' => null, 'drink' => '', 'price' => '', 'info' => '',
            'day' => $last['day'] ?? $this->schedule()->days()[0],
            'from' => $from,
            'to' => Carbon::parse($from)->addHour()->format('H:i'),
        ];
    }

    public function removeHappyHour(int $index): void
    {
        unset($this->happyHours[$index]);
        $this->happyHours = array_values($this->happyHours);
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->validateHappyHours();
        $this->saveHappyHours();
        $this->saveMenus();
        $this->announce(['last_round' => $this->lastRound, 'closing' => $this->closing]);

        unset($this->event);
        $this->lastRound = $this->event->last_round;
        $this->closing = $this->event->closing;
        $this->fillHappyHours();
        Flux::toast(text: __('admin.events.saved'), variant: 'success');
    }

    private function validateHappyHours(): void
    {
        try {
            $this->validate([
                'happyHours' => ['array', 'max:50'],
                'happyHours.*.drink' => ['required', 'string', 'max:40'],
                'happyHours.*.price' => ['required', 'string', 'max:20'],
                'happyHours.*.info' => ['nullable', 'string', 'max:80'],
                'happyHours.*.day' => ['required', 'date_format:Y-m-d'],
                'happyHours.*.from' => ['required', 'date_format:H:i'],
                'happyHours.*.to' => ['required', 'date_format:H:i', 'different:happyHours.*.from'],
            ], [], [
                'happyHours.*.drink' => __('admin.events.drink'),
                'happyHours.*.price' => __('common.price'),
                'happyHours.*.info' => __('admin.events.note'),
                'happyHours.*.day' => __('admin.events.day'),
                'happyHours.*.from' => __('admin.events.start'),
                'happyHours.*.to' => __('admin.events.end'),
            ]);
        } catch (ValidationException $e) {
            $this->tab = 'happy-hours';

            throw $e;
        }
    }

    private function saveHappyHours(): void
    {
        $existing = $this->event->happyHours()->get();
        $kept = [];

        foreach ($this->happyHours as $row) {
            $happyHour = ($row['id'] ?? null) === null
                ? $this->event->happyHours()->make()
                : ($existing->find($row['id']) ?? abort(404));

            $happyHour->fill([
                'drink' => trim($row['drink']),
                'price' => trim($row['price']),
                'info' => trim((string) $row['info']) ?: null,
            ]);

            if (! $happyHour->exists || array_diff_assoc($this->times($happyHour), $row) !== []) {
                $from = $this->schedule()->at($row['day'], $row['from']);
                $to = $from->copy()->setTimeFromTimeString($row['to']);
                $happyHour->fill(['starts_at' => $from, 'ends_at' => $to->lessThanOrEqualTo($from) ? $to->addDay() : $to]);
            }

            if ($happyHour->isDirty()) {
                $happyHour->save();
            }

            $kept[] = $happyHour->id;
        }

        $existing->except($kept)->each(fn (HappyHour $happyHour) => $happyHour->delete());
    }

    /** Karten, die andere Gruppen verwalten, bleiben zugeordnet. */
    private function saveMenus(): void
    {
        $manageable = $this->menus->modelKeys();
        $foreign = $this->event->menus()->pluck('menus.id')->diff($manageable);
        $changes = $this->event->menus()->sync($foreign->merge(array_intersect($manageable, array_map('intval', $this->menuIds)))->all());

        if (array_filter($changes) !== []) {
            Monitor::notifyAll(Monitor::showing('menus'));
        }
    }

    /**
     * @param  array{last_round: bool, closing: bool}  $settings
     */
    private function announce(array $settings): void
    {
        if (! $this->event->hasEndTime()) {
            return;
        }

        $this->event->forceFill($settings)->save();
        $slides = ['last_round' => ['last_round'], 'closing' => ['closing', 'closed']];
        $changed = array_merge(...array_values(array_intersect_key($slides, $this->event->getChanges())));

        if ($changed !== []) {
            Monitor::notifyAll(Monitor::query()->where(function ($query) use ($changed) {
                foreach ($changed as $slide) {
                    $query->orWhereJsonContains('slides', $slide);
                }
            }));
        }
    }

    private function fillHappyHours(): void
    {
        $this->happyHours = $this->event->happyHours()->orderBy('starts_at')->orderBy('id')->get()
            ->map(fn (HappyHour $happyHour) => [
                'id' => $happyHour->id,
                'drink' => $happyHour->drink,
                'price' => $happyHour->price,
                'info' => (string) $happyHour->info,
                ...$this->times($happyHour),
            ])->values()->all();
        unset($this->days);
    }

    /** @return array{day: string, from: string, to: string} */
    private function times(HappyHour $happyHour): array
    {
        return [
            'day' => $this->schedule()->dayOf($happyHour->starts_at),
            'from' => $happyHour->starts_at->format('H:i'),
            'to' => $happyHour->ends_at->format('H:i'),
        ];
    }

    private function schedule(): EventSchedule
    {
        return new EventSchedule($this->event);
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }
}; ?>

@php
    $event = $this->event;
    $place = $event->location->name ?? $event->location_raw;
    $clock = fn (string $method, int $minutes) => $event->ends_at?->copy()->{$method}($minutes)->format('H:i');
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="xl" level="1" class="[overflow-wrap:anywhere]" lang="{{ \App\Support\Locale::DEFAULT }}">{{ $event->title }}</flux:heading>
                @if ($event->isCancelled())
                    <flux:badge color="red" size="sm">{{ __('common.cancelled') }}</flux:badge>
                @endif
            </div>
            <flux:subheading>{{ collect([$event->timeLabel(withDate: true), $place, $event->group->name])->filter()->implode(' · ') }}</flux:subheading>
        </div>

        @if ($event->group->is_public)
            <flux:button :href="$event->pageUrl()" icon="external-link" target="_blank">{{ __('admin.profile.public_page') }}</flux:button>
        @endif
    </div>

    @include('partials.admin.tabs', [
        'tabs' => [
            'details' => __('admin.events.details'),
            'happy-hours' => __('admin.events.happy_hours'),
            'menus' => __('common.drinks_menus'),
            'closing' => __('admin.events.last_round_and_closing'),
        ],
        'counts' => ['happy-hours' => count($happyHours), 'menus' => count($menuIds)],
    ])

    @if ($tab === 'details')
        <div class="space-y-6">
            <flux:text>{{ __('admin.events.details_hint') }}</flux:text>

            <dl class="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-[10rem_minmax(0,1fr)] [&_dt]:text-zinc-500 dark:[&_dt]:text-zinc-400 [&_dd]:text-zinc-800 dark:[&_dd]:text-white">
                <dt>{{ __('admin.events.date') }}</dt>
                <dd>{{ $event->timeLabel(withDate: true) }}</dd>

                <dt>{{ __('common.group') }}</dt>
                <dd class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background-color: {{ $event->group->color }}"></span>{{ $event->group->name }}</dd>

                <dt>{{ __('common.location') }}</dt>
                <dd>
                    {{ $place ?? '—' }}
                    @if (! $event->location && $event->location_raw)
                        <span class="text-zinc-500 dark:text-zinc-400">({{ __('admin.events.unmatched') }})</span>
                    @endif
                </dd>

                <dt>{{ __('common.tags') }}</dt>
                <dd class="flex flex-wrap gap-1">
                    @forelse ($event->tags as $tag)
                        <flux:badge size="sm">{{ $tag->name }}</flux:badge>
                    @empty
                        —
                    @endforelse
                </dd>

                @if ($event->link())
                    <dt>{{ __('common.website') }}</dt>
                    <dd class="[overflow-wrap:anywhere]"><flux:link :href="$event->link()" target="_blank" rel="noopener noreferrer">{{ $event->link() }}</flux:link></dd>
                @endif

                <dt>{{ __('common.description') }}</dt>
                <dd class="whitespace-pre-line [overflow-wrap:anywhere]" lang="{{ \App\Support\Locale::DEFAULT }}">{{ $event->description ? \App\Support\LinkedText::html($event->description) : '—' }}</dd>
            </dl>
        </div>
    @else
        <form wire:submit="save" wire:key="tab-{{ $tab }}" class="space-y-6">
            @if ($tab === 'menus')
                @if ($this->menus->isNotEmpty())
                    <flux:text>{{ $event->hasEndTime() ? __('admin.events.menus_hint') : __('admin.events.needs_end') }}</flux:text>
                    <flux:checkbox.group wire:model="menuIds" :aria-label="__('common.drinks_menus')">
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($this->menus as $menu)
                                <flux:checkbox :value="(string) $menu->id" :label="$menu->name" :disabled="! $event->hasEndTime()" />
                            @endforeach
                        </div>
                    </flux:checkbox.group>
                @else
                    <flux:callout icon="info" :heading="__('admin.menus.empty')" />
                @endif
                <flux:button size="sm" icon="martini" :href="route('admin.menus')" wire:navigate>{{ __('admin.events.manage_menus') }}</flux:button>
            @elseif ($tab === 'closing')
                <flux:switch wire:model="lastRound" align="left" :label="__('admin.events.announce_last_round')" :disabled="! $event->hasEndTime()"
                    :description="$event->hasEndTime()
                        ? __('admin.events.last_round_hint', ['from' => $clock('subMinutes', Event::LAST_ROUND), 'to' => $clock('subMinutes', Event::LAST_ORDERS)])
                        : __('admin.events.needs_end')" />

                <flux:switch wire:model="closing" align="left" :label="__('admin.events.announce_closing')" :disabled="! $event->hasEndTime()"
                    :description="$event->hasEndTime()
                        ? __('admin.events.closing_hint', ['from' => $clock('subMinutes', Event::LAST_ORDERS), 'to' => $clock('addMinutes', Event::CLOSED_FOR)])
                        : __('admin.events.needs_end')" />
            @else
                <flux:text>{{ __('admin.events.happy_hours_hint') }}</flux:text>

                @php($multiDay = count($this->days) > 1)
                <div class="space-y-3">
                    @forelse ($happyHours as $index => $row)
                        <div wire:key="happy-hour-{{ $index }}-{{ $row['id'] ?? 'new' }}" role="group" aria-label="{{ __('admin.events.happy_hour_number', ['number' => $index + 1]) }}"
                             class="flex items-start gap-2 rounded-lg border border-zinc-200 bg-white p-3 dark:border-zinc-700 dark:bg-zinc-800">
                            <div @class(['grid min-w-0 flex-1 grid-cols-2 items-start gap-3', $multiDay ? 'xl:grid-cols-[2fr_1fr_1.25fr_1fr_1fr_2fr]' : 'xl:grid-cols-[2fr_1fr_1fr_1fr_2fr]'])>
                                <flux:input wire:model="happyHours.{{ $index }}.drink" :label="__('admin.events.drink')" :placeholder="__('common.example_cocktails')" maxlength="40" required />
                                <flux:input wire:model="happyHours.{{ $index }}.price" :label="__('common.price')" :placeholder="__('admin.events.price_example')" maxlength="20" required />
                                @if ($multiDay)
                                    <div class="max-xl:col-span-2">
                                        <flux:select wire:model="happyHours.{{ $index }}.day" :label="__('admin.events.day')">
                                            @foreach ($this->days as $day)
                                                <flux:select.option :value="$day">{{ \Illuminate\Support\Carbon::parse($day)->isoFormat(__('formats.weekday_short_date')) }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    </div>
                                @endif
                                <flux:input wire:model="happyHours.{{ $index }}.from" type="time" :label="__('admin.events.start')" required />
                                <flux:input wire:model="happyHours.{{ $index }}.to" type="time" :label="__('admin.events.end')" required />
                                <div class="max-xl:col-span-2">
                                    <flux:input wire:model="happyHours.{{ $index }}.info" :label="__('admin.events.note')" :placeholder="__('admin.events.note_example')" maxlength="80" />
                                </div>
                            </div>
                            <flux:button variant="ghost" icon="trash" wire:click="removeHappyHour({{ $index }})" :aria-label="__('common.remove')" class="mt-7 shrink-0" />
                        </div>
                    @empty
                        <flux:text>{{ __('admin.events.no_happy_hours') }}</flux:text>
                    @endforelse
                </div>
                <flux:error name="happyHours" />
            @endif

            <div class="flex flex-wrap gap-2">
                @if ($tab === 'happy-hours')
                    <flux:button icon="plus" wire:click="addHappyHour">{{ __('admin.events.add_happy_hour') }}</flux:button>
                @endif
                <flux:button type="submit" variant="primary" icon="save" class="ms-auto">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    @endif
</div>
