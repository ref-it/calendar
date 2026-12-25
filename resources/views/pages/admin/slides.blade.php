<?php

use App\Livewire\Concerns\AssignsOidcGroups;
use App\Models\Monitor;
use App\Models\Slide;
use App\Models\SlideSource;
use Flux\Flux;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Bilder und Videos')] class extends Component {
    use AssignsOidcGroups;
    use WithFileUploads;

    public const WEEKDAYS = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    public ?int $editingId = null;

    public string $name = '';
    public int $duration = 12;
    public string $background = '#000000';
    public bool $is_enabled = true;
    public string $starts_on = '';
    public string $ends_on = '';
    /** @var list<string> */
    public array $weekdays = [];
    public string $start_time = '';
    public string $end_time = '';
    /** @var list<string> */
    public array $monitor_ids = [];
    /** @var list<UploadedFile> */
    public array $files = [];

    /**
     * @return Collection<int, Slide>
     */
    #[Computed]
    public function slides(): Collection
    {
        return Slide::query()->manageableBy($this->user())->with('sources')->withCount('monitors')->orderBy('name')->get();
    }

    #[Computed]
    public function editing(): ?Slide
    {
        return $this->editingId ? Slide::manageableBy($this->user())->with('sources')->find($this->editingId) : null;
    }

    public function create(): void
    {
        $this->resetForm();
        $this->fillOidcGroups(null, exists: false);
        Flux::modal('slide-form')->show();
    }

    public function edit(int $id): void
    {
        $this->resetForm();
        $slide = Slide::manageableBy($this->user())->with('monitors')->findOrFail($id);

        $this->editingId = $slide->id;
        $this->fillOidcGroups($slide->oidc_groups, exists: true);
        $this->name = $slide->name;
        $this->duration = $slide->duration ?? 12;
        $this->background = $slide->background;
        $this->is_enabled = $slide->is_enabled;
        $this->starts_on = (string) $slide->starts_on?->toDateString();
        $this->ends_on = (string) $slide->ends_on?->toDateString();
        $this->weekdays = array_map('strval', $slide->weekdays ?? []);
        $this->start_time = $slide->start_time ? substr($slide->start_time, 0, 5) : '';
        $this->end_time = $slide->end_time ? substr($slide->end_time, 0, 5) : '';
        $this->monitor_ids = $slide->monitors->pluck('id')->map(fn ($id) => (string) $id)->all();

        Flux::modal('slide-form')->show();
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            ...$this->oidcGroupRules(),
            'name' => ['required', 'string', 'max:255'],
            'duration' => ['integer', 'min:3', 'max:600'],
            'background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_enabled' => ['boolean'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'monitor_ids.*' => ['integer', 'exists:monitors,id'],
            'files' => [$this->editingId ? 'array' : 'required', 'array'],
            'files.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif,image/avif,video/mp4,video/webm', 'max:'.config('calendar.monitors.media_max_size')],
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
            'duration' => 'Anzeigedauer',
            'background' => 'Hintergrundfarbe',
            'starts_on' => 'Erster Tag',
            'ends_on' => 'Letzter Tag',
            'start_time' => 'Von',
            'end_time' => 'Bis',
            'files' => 'Dateien',
            'files.*' => 'Datei',
        ];
    }

    public function save(): void
    {
        $this->validate();

        $slide = $this->editingId ? Slide::manageableBy($this->user())->findOrFail($this->editingId) : new Slide;
        $types = collect($this->files)->map(fn (UploadedFile $file) => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image')->unique();
        $type = $types->first() ?? $slide->type;

        if ($types->count() > 1 || ($slide->exists && $types->isNotEmpty() && $type !== $slide->type)) {
            $this->addError('files', __('Eine Folie enthält entweder Bilder oder Videos, nicht beides.'));

            return;
        }

        $slide->fill([
            'name' => $this->name,
            'oidc_groups' => $this->resolveOidcGroups($slide->oidc_groups),
            'type' => $type,
            'duration' => $this->duration,
            'background' => $this->background,
            'is_enabled' => $this->is_enabled,
            'starts_on' => $this->starts_on ?: null,
            'ends_on' => $this->ends_on ?: null,
            'weekdays' => $this->weekdays === [] ? null : array_map('intval', $this->weekdays),
            'start_time' => $this->start_time ?: null,
            'end_time' => $this->end_time ?: null,
        ]);
        $slide->saveQuietly();

        foreach ($this->files as $file) {
            $size = $type === 'image' ? @getimagesize($file->getRealPath()) : false;

            $slide->sources()->create([
                'path' => $file->store('slides', Slide::DISK),
                'mime_type' => (string) $file->getMimeType(),
                'width' => $size ? $size[0] : null,
                'height' => $size ? $size[1] : null,
            ]);
        }

        $manageable = Monitor::manageableBy($this->user())->pluck('id');
        $previous = $slide->monitors()->pluck('monitors.id');
        $selected = $manageable->intersect(array_map('intval', $this->monitor_ids));
        $slide->monitors()->sync($previous->diff($manageable)->merge($selected)->unique()->values()->all());
        Monitor::query()->whereIn('id', $previous->merge($selected)->unique())->get()->each->notify();

        Flux::modal('slide-form')->close();
        Flux::toast(text: __('„:name“ gespeichert.', ['name' => $slide->name]), variant: 'success');
        $this->resetForm();
    }

    public function removeSource(int $id): void
    {
        $source = SlideSource::query()->where('slide_id', $this->editing?->id ?? abort(404))->findOrFail($id);

        if ($source->slide->sources()->count() <= 1) {
            $this->addError('files', __('Die letzte Datei kann nicht entfernt werden. Bitte zuerst eine andere hochladen oder die Folie löschen.'));

            return;
        }

        $source->delete();
        $source->slide->notifyMonitors();
        unset($this->editing);
    }

    public function toggle(int $id): void
    {
        $slide = Slide::manageableBy($this->user())->findOrFail($id);
        $slide->update(['is_enabled' => ! $slide->is_enabled]);
    }

    public function delete(int $id): void
    {
        $slide = Slide::manageableBy($this->user())->findOrFail($id);
        $slide->notifyMonitors();
        $slide->delete();

        Flux::modal('delete-slide-'.$id)->close();
        Flux::toast(text: __('„:name“ gelöscht.', ['name' => $slide->name]));
    }

    public static function schedule(Slide $slide): string
    {
        $parts = [];

        if ($slide->starts_on || $slide->ends_on) {
            $parts[] = trim(($slide->starts_on?->isoFormat('D.M.YYYY') ?? '').' – '.($slide->ends_on?->isoFormat('D.M.YYYY') ?? ''));
        }

        if ($slide->weekdays) {
            $parts[] = collect($slide->weekdays)->sort()->map(fn (int $day) => self::WEEKDAYS[$day])->implode(', ');
        }

        if ($slide->start_time || $slide->end_time) {
            $parts[] = substr((string) $slide->start_time, 0, 5).'–'.substr((string) $slide->end_time, 0, 5).' Uhr';
        }

        return $parts === [] ? __('immer') : implode(' · ', $parts);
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
            <flux:heading size="xl" level="1">{{ __('Bilder und Videos') }}</flux:heading>
            <flux:subheading>{{ __('Folien mit eigenen Bildern oder Videos für die Monitore, auf Wunsch nur zu bestimmten Zeiten.') }}</flux:subheading>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->oidcGroups() !== [])
            <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Neue Folie') }}</flux:button>
        @endif
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Folie') }}</flux:table.column>
            <flux:table.column>{{ __('Zeitplan') }}</flux:table.column>
            <flux:table.column>{{ __('Monitore') }}</flux:table.column>
            <flux:table.column>{{ __('Aktiv') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->slides as $slide)
                @php($preview = $slide->sources->first())
                <flux:table.row :key="$slide->id">
                    <flux:table.cell>
                        <div class="flex items-center gap-3">
                            <div class="flex h-12 w-20 shrink-0 items-center justify-center overflow-hidden rounded-md" style="background-color: {{ $slide->background }}">
                                @if ($preview && $slide->type === 'image')
                                    <img src="{{ Storage::disk(Slide::DISK)->url($preview->path) }}" alt="" class="size-full object-contain" />
                                @else
                                    <flux:icon name="film" class="size-6 text-white" />
                                @endif
                            </div>
                            <div>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $slide->name }}</div>
                                <div class="text-xs text-zinc-500">
                                    {{ collect([
                                        $slide->type === 'video' ? __('Video') : __('Bild'),
                                        trans_choice(':count Datei|:count Dateien', $slide->sources->count()),
                                        $slide->type === 'image' ? trans_choice(':count Sekunde|:count Sekunden', $slide->duration ?? 12) : null,
                                    ])->filter()->implode(', ') }}
                                </div>
                            </div>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $this->schedule($slide) }}</flux:table.cell>
                    <flux:table.cell>{{ $slide->monitors_count }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:switch :checked="$slide->is_enabled" wire:click="toggle({{ $slide->id }})" :aria-label="__('„:name“ anzeigen', ['name' => $slide->name])" />
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:dropdown>
                            <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('Aktionen für :name', ['name' => $slide->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil" wire:click="edit({{ $slide->id }})">{{ __('Bearbeiten') }}</flux:menu.item>
                                <flux:modal.trigger :name="'delete-slide-'.$slide->id">
                                    <flux:menu.item icon="trash" variant="danger">{{ __('Löschen') }}</flux:menu.item>
                                </flux:modal.trigger>
                            </flux:menu>
                        </flux:dropdown>

                        <flux:modal :name="'delete-slide-'.$slide->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Folie löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __('„:name“ wird mitsamt den hochgeladenen Dateien gelöscht.', ['name' => $slide->name]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $slide->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="py-8 text-center">
                        <flux:text>{{ __('Noch keine Bilder oder Videos hochgeladen.') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="slide-form" class="w-full md:w-[44rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Folie bearbeiten') : __('Neue Folie') }}</flux:heading>

            <div class="grid gap-4 sm:grid-cols-[1fr_auto]">
                <flux:input wire:model="name" :label="__('Name')" required />
                <flux:field>
                    <flux:label>{{ __('Hintergrund') }}</flux:label>
                    <input type="color" wire:model="background" class="h-10 w-16 cursor-pointer rounded-lg border border-zinc-200 bg-white p-1 dark:border-zinc-600 dark:bg-zinc-700" />
                    <flux:error name="background" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>{{ __('Dateien') }}</flux:label>
                <flux:description>{{ __('Bilder (JPEG, PNG, WebP, GIF, AVIF) oder Videos (MP4, WebM). Mehrere Dateien in verschiedenen Seitenverhältnissen sind möglich, der Monitor wählt die passendste.') }}</flux:description>

                @if ($this->editing && $this->editing->sources->isNotEmpty())
                    <div class="flex flex-wrap gap-3">
                        @foreach ($this->editing->sources as $source)
                            <div class="relative flex h-24 w-36 items-center justify-center overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-600" style="background-color: {{ $background }}" wire:key="source-{{ $source->id }}">
                                @if ($this->editing->type === 'image')
                                    <img src="{{ Storage::disk(Slide::DISK)->url($source->path) }}" alt="" class="size-full object-contain" />
                                @else
                                    <flux:icon name="film" class="size-8 text-white" />
                                @endif
                                <span class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 text-xs text-white">
                                    {{ $source->width && $source->height ? $source->width.' × '.$source->height : strtoupper(Str::after($source->mime_type, '/')) }}
                                </span>
                                <flux:button size="xs" variant="danger" icon="trash" class="absolute! top-1 right-1" wire:click="removeSource({{ $source->id }})" :aria-label="__('Datei entfernen')" />
                            </div>
                        @endforeach
                    </div>
                @endif

                <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-zinc-300 px-4 py-3 hover:bg-zinc-50 dark:border-zinc-600 dark:hover:bg-zinc-700">
                    <flux:icon name="upload" class="size-5 text-zinc-500" />
                    <span class="text-sm">{{ $editingId ? __('Weitere Dateien hinzufügen') : __('Dateien auswählen') }}</span>
                    <input type="file" wire:model="files" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/avif,video/mp4,video/webm" class="sr-only" />
                </label>
                <div wire:loading wire:target="files" class="flex items-center gap-2 text-sm text-zinc-500">
                    <flux:icon.loading class="size-4" /> {{ __('Wird hochgeladen …') }}
                </div>
                @if ($files !== [])
                    <ul class="space-y-1 text-sm">
                        @foreach ($files as $file)
                            <li class="flex items-center gap-2"><flux:icon name="images" class="size-4 text-zinc-500" />{{ $file->getClientOriginalName() }}</li>
                        @endforeach
                    </ul>
                @endif
                <flux:error name="files" />
                <flux:error name="files.*" />
            </flux:field>

            <flux:input wire:model="duration" type="number" min="3" max="600" :label="__('Anzeigedauer (Sekunden)')" :description:trailing="__('Gilt für Bilder; Videos laufen bis zum Ende.')" />
            <flux:switch wire:model="is_enabled" :label="__('Auf den Monitoren anzeigen')" align="left" />

            <flux:separator :text="__('Zeitplan')" />

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="starts_on" type="date" :label="__('Erster Tag')" />
                <flux:input wire:model="ends_on" type="date" :label="__('Letzter Tag')" />
            </div>

            <flux:checkbox.group wire:model="weekdays" :label="__('Wochentage')" :description="__('Ohne Auswahl an allen Tagen.')">
                <div class="flex flex-wrap gap-4">
                    @foreach (self::WEEKDAYS as $day => $label)
                        <flux:checkbox :value="(string) $day" :label="$label" />
                    @endforeach
                </div>
            </flux:checkbox.group>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <flux:input wire:model="start_time" type="time" :label="__('Von')" />
                <flux:input wire:model="end_time" type="time" :label="__('Bis')" />
            </div>

            @include('partials.admin.oidc-groups')

            <flux:separator :text="__('Monitore')" />

            @php($monitors = Monitor::query()->manageableBy(auth()->user())->orderBy('name')->get(['id', 'name']))
            @if ($monitors->isEmpty())
                <flux:text size="sm">{{ __('Noch keine Monitore angelegt.') }}</flux:text>
            @else
                <flux:checkbox.group wire:model="monitor_ids" :description="__('Auf dem Monitor muss außerdem der Inhalt „Bilder und Videos“ aktiviert sein.')">
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($monitors as $monitor)
                            <flux:checkbox :value="(string) $monitor->id" :label="$monitor->name" />
                        @endforeach
                    </div>
                </flux:checkbox.group>
            @endif

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save" wire:loading.attr="disabled" wire:target="files,save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
