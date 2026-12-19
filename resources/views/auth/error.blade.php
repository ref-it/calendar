<x-layouts.auth>
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Anmeldung nicht möglich')" :description="$message" />

        <div class="flex flex-col gap-2">
            @if ($retry)
                <flux:button :href="route('login')" variant="primary" icon="refresh-cw" class="w-full">
                    {{ __('Erneut versuchen') }}
                </flux:button>
            @endif

            <flux:button :href="route('home')" variant="ghost" icon="arrow-left" class="w-full">
                {{ __('Zurück zum Kalender') }}
            </flux:button>
        </div>
    </div>
</x-layouts.auth>
