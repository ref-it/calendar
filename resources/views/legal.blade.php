{{-- Impressum, Datenschutzerklärung oder Barrierefreiheit; $title, $text (LegalText) --}}
<x-layouts.public :title="$title">
    <article class="mx-auto max-w-7xl space-y-6">
        <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
        <div class="legal-text max-w-3xl">{!! $text->html() !!}</div>
    </article>
</x-layouts.public>
