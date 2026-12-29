{{-- Termine als Kalender-Abo; $url (Adresse der iCalendar-Datei) --}}
<div x-data="copyText">
    <flux:dropdown>
        <flux:button size="sm" variant="primary" icon="calendar-plus" icon:trailing="chevron-down">{{ __('calendar.subscribe.title') }}</flux:button>
        <flux:menu>
            <flux:menu.item icon="calendar-days" :href="preg_replace('/^https?/', 'webcal', $url)">{{ __('calendar.subscribe.open') }}</flux:menu.item>
            <flux:menu.item icon="copy" x-on:click="copy()">{{ __('calendar.subscribe.copy') }}</flux:menu.item>
        </flux:menu>
    </flux:dropdown>
    <span x-ref="source" class="hidden">{{ $url }}</span>
    <span role="status" class="text-sm text-zinc-600 dark:text-zinc-300"><span x-show="copied" x-cloak>{{ __('calendar.subscribe.copied') }}</span></span>
</div>
