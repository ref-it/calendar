<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Models\LegalText;
use Flux\Flux;
use Livewire\Component;

new #[TranslatedTitle('admin.legal.title')] class extends Component {
    /** @var array<string, string> Typ => Markdown */
    public array $texts = [];

    public function mount(): void
    {
        $stored = LegalText::pluck('content', 'type');

        foreach (array_keys(LegalText::TYPES) as $type) {
            $this->texts[$type] = (string) ($stored[$type] ?? '');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return collect(LegalText::TYPES)
            ->mapWithKeys(fn ($info, string $type) => ["texts.{$type}" => ['nullable', 'string', 'max:100000']])
            ->all();
    }

    public function save(): void
    {
        $this->validate();

        foreach (array_keys(LegalText::TYPES) as $type) {
            $content = trim($this->texts[$type] ?? '');
            LegalText::updateOrCreate(['type' => $type], ['content' => $content !== '' ? $content : null]);
        }

        Flux::toast(text: __('admin.legal.saved'), variant: 'success');
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('admin.legal.title') }}</flux:heading>
        <flux:subheading>
            {{ __('admin.legal.intro') }}
        </flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6">
        @foreach (LegalText::TYPES as $type => $slug)
            <flux:field>
                <div class="flex items-center justify-between gap-4">
                    <flux:label>{{ LegalText::title($type) }}</flux:label>
                    @if (filled($texts[$type] ?? ''))
                        <flux:button size="sm" icon="external-link" :href="route('legal', $slug)" target="_blank">{{ __('admin.legal.view') }}</flux:button>
                    @endif
                </div>
                <flux:textarea wire:model="texts.{{ $type }}" rows="8" class="font-mono text-sm" />
                <flux:error name="texts.{{ $type }}" />
            </flux:field>
        @endforeach

        <div class="flex">
            <flux:button type="submit" variant="primary" icon="save" class="ms-auto">{{ __('common.save') }}</flux:button>
        </div>
    </form>
</div>
