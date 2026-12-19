{{-- Einträge des Info-Menüs (wie in GISELA); nur einbinden, wenn LegalText::menu() nicht leer ist --}}
@foreach (\App\Models\LegalText::menu() as $link)
    <flux:navmenu.item :href="$link['url']" wire:navigate>{{ $link['label'] }}</flux:navmenu.item>
@endforeach
