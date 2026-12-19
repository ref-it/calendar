<?php

use App\Models\LegalText;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Rechtliches')] class extends Component {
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

        Flux::toast(text: __('Gespeichert.'), variant: 'success');
    }
}; ?>

<div class="space-y-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Rechtliches') }}</flux:heading>
        <flux:subheading>
            {{ __('Texte für das Info-Menü. Formatierung mit Markdown, z. B. „## Überschrift“, „**fett**“ oder „[Text](https://…)“. Leere Texte erscheinen nicht im Menü.') }}
        </flux:subheading>
    </div>

    <form wire:submit="save" class="space-y-6">
        @foreach (LegalText::TYPES as $type => [$label, $slug])
            <flux:field>
                <div class="flex items-baseline justify-between gap-4">
                    <flux:label>{{ $label }}</flux:label>
                    @if (filled($texts[$type] ?? ''))
                        <flux:link :href="route('legal', $slug)" target="_blank" class="text-sm">{{ __('Ansehen') }}</flux:link>
                    @endif
                </div>
                <flux:textarea wire:model="texts.{{ $type }}" rows="8" class="font-mono text-sm" />
                <flux:error name="texts.{{ $type }}" />
            </flux:field>
        @endforeach

        <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
    </form>
</div>
