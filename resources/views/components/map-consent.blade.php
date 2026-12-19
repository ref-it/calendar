{{--
    Platzhalter über einer Karte, bis der Besuch dem Laden vom Kartendienst
    zustimmt (siehe resources/js/consent.js). Der umgebende Container braucht
    "relative".
--}}
@php
    $provider = config('calendar.map_provider') ?: parse_url((string) config('calendar.map_style'), PHP_URL_HOST);
    $privacyUrl = config('calendar.map_privacy_url');
@endphp

<div x-data x-show="!$store.maps.granted"
     class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-3 overflow-y-auto bg-zinc-100 p-4 text-center dark:bg-zinc-800">
    <flux:icon.map class="size-8 shrink-0 text-zinc-400 dark:text-zinc-500" />
    <flux:text class="text-sm">
        {{ __('Die Karte wird von :provider geladen.', ['provider' => $provider]) }}
        @if (filled($privacyUrl))
            <span class="mt-1 block"><flux:link href="{{ $privacyUrl }}" target="_blank" rel="noopener noreferrer">{{ __('Datenschutzerklärung') }}</flux:link></span>
        @endif
    </flux:text>
    <flux:button size="sm" icon="map" x-on:click="$store.maps.grant()">{{ __('Karte laden') }}</flux:button>
    <flux:checkbox x-model="$store.maps.always" :label="__('Karten immer anzeigen')" />
</div>

<div x-data x-show="$store.maps.granted && $store.maps.always" x-cloak class="absolute bottom-1 left-1 z-10">
    <button type="button" x-on:click="$store.maps.forget()"
            class="rounded bg-white/80 px-1.5 py-0.5 text-xs text-zinc-600 hover:text-zinc-900 dark:bg-zinc-900/80 dark:text-zinc-300 dark:hover:text-white">
        {{ __('Karten nicht mehr automatisch laden') }}
    </button>
</div>
