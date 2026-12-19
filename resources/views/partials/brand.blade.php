{{-- Instanzspezifisches Logo in public/ ablegen (wie bei GISELA): logo.svg für breite,
     logo-small.svg für schmale Bildschirme. Fehlt eines davon, wird der App-Name angezeigt. --}}
@if (file_exists(public_path('logo.svg')) && file_exists(public_path('logo-small.svg')))
    <img class="hidden h-8 w-auto lg:inline" src="{{ asset('logo.svg') }}" alt="{{ config('app.name') }}">
    <img class="h-8 w-auto lg:hidden" src="{{ asset('logo-small.svg') }}" alt="{{ config('app.name') }}">
@else
    <span class="text-xl font-semibold text-zinc-800 dark:text-white">{{ config('app.name') }}</span>
@endif
