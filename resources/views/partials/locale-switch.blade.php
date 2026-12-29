{{-- Sprachauswahl für Seitenleisten; die Kopfzeilen nutzen partials/locale-menu --}}
<div class="mt-6 mb-2 leading-6 font-semibold text-zinc-600 dark:text-zinc-300">{{ __('common.language') }}</div>
@foreach (\App\Support\Locale::NAMES as $locale => $name)
    <flux:sidebar.item icon="languages" :href="route('locale', $locale)" :current="app()->getLocale() === $locale" lang="{{ $locale }}">{{ $name }}</flux:sidebar.item>
@endforeach
