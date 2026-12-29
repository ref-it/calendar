{{-- Sprachauswahl für Kopfzeilen --}}
<flux:dropdown position="bottom" align="end">
    <flux:button icon="languages" variant="ghost" :tooltip="__('common.language')" :aria-label="__('common.language')" />
    <flux:navmenu>
        @foreach (\App\Support\Locale::NAMES as $locale => $name)
            <flux:navmenu.item :href="route('locale', $locale)" lang="{{ $locale }}" :aria-current="app()->getLocale() === $locale ? 'true' : null">
                {{ $name }}
                @if (app()->getLocale() === $locale)
                    <flux:icon.check variant="micro" class="ms-auto" />
                @endif
            </flux:navmenu.item>
        @endforeach
    </flux:navmenu>
</flux:dropdown>
