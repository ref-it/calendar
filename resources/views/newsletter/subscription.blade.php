<x-layouts.public :title="__('common.newsletter')">
    <div class="mx-auto max-w-7xl space-y-6">
        <flux:heading size="xl" level="1">{{ __('common.newsletter') }}</flux:heading>

        @if ($state === 'pending')
            <flux:text>{{ __('newsletter.question', ['email' => $subscriber->email]) }}</flux:text>
            <form method="post" action="{{ route('newsletter.confirm', $subscriber) }}">
                @csrf
                <flux:button type="submit" variant="primary" icon="check">{{ __('newsletter.confirm') }}</flux:button>
            </form>
        @elseif ($state === 'confirmed')
            <flux:text>{{ __('newsletter.confirmed', ['email' => $subscriber->email]) }}</flux:text>
            @if ($subscriber->can_unsubscribe)
                <form method="post" action="{{ route('newsletter.unsubscribe', $subscriber) }}">
                    <flux:button type="submit" icon="x">{{ __('newsletter.unsubscribe') }}</flux:button>
                </form>
            @else
                <flux:text>{{ __('newsletter.locked') }}</flux:text>
            @endif
        @else
            <flux:text>{{ __('newsletter.unsubscribed') }}</flux:text>
            <flux:button :href="route('home')" icon="calendar-days">{{ __('newsletter.to_calendar') }}</flux:button>
        @endif
    </div>
</x-layouts.public>
