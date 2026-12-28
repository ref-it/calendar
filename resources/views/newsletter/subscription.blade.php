<x-layouts.public :title="__('Newsletter')">
    <div class="mx-auto max-w-7xl space-y-6">
        <flux:heading size="xl" level="1">{{ __('Newsletter') }}</flux:heading>

        @if ($state === 'pending')
            <flux:text>{{ __('Möchtest du den Newsletter an :email bekommen?', ['email' => $subscriber->email]) }}</flux:text>
            <form method="post" action="{{ route('newsletter.confirm', $subscriber) }}">
                @csrf
                <flux:button type="submit" variant="primary" icon="check">{{ __('Anmeldung bestätigen') }}</flux:button>
            </form>
        @elseif ($state === 'confirmed')
            <flux:text>{{ __('Der Newsletter geht jeden Sonntag an :email.', ['email' => $subscriber->email]) }}</flux:text>
            @if ($subscriber->can_unsubscribe)
                <form method="post" action="{{ route('newsletter.unsubscribe', $subscriber) }}">
                    <flux:button type="submit" icon="x">{{ __('Abmelden') }}</flux:button>
                </form>
            @else
                <flux:text>{{ __('Diese Adresse kann nur von der Kalenderverwaltung abgemeldet werden.') }}</flux:text>
            @endif
        @else
            <flux:text>{{ __('Du bist abgemeldet. Deine E-Mail-Adresse wurde gelöscht.') }}</flux:text>
            <flux:button :href="route('home')" icon="calendar-days">{{ __('Zum Kalender') }}</flux:button>
        @endif
    </div>
</x-layouts.public>
