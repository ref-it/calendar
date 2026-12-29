<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Mail\NewsletterConfirmation;
use App\Models\LegalText;
use App\Models\NewsletterSubscriber;
use App\Support\Captcha;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

new #[Layout('components.layouts.public'), TranslatedTitle('common.newsletter')] class extends Component {
    public string $email = '';

    public string $captcha = '';

    public bool $sent = false;

    public function subscribe(): void
    {
        abort_unless(NewsletterSubscriber::signupEnabled(), 404);

        $this->email = Str::lower(trim($this->email));
        $this->validate(['email' => NewsletterSubscriber::EMAIL_RULES], [], ['email' => __('newsletter.email')]);

        $solution = $this->captcha;
        $this->reset('captcha');
        $this->dispatch('captcha-reset');

        if (! app(Captcha::class)->verify($solution)) {
            throw ValidationException::withMessages(['captcha' => __('newsletter.captcha_missing')]);
        }

        if (! RateLimiter::attempt('newsletter-ip:'.request()->ip(), 5, fn () => true, 600)) {
            throw ValidationException::withMessages(['email' => __('newsletter.throttled')]);
        }

        $addressKey = 'newsletter-address:'.sha1($this->email);

        if (! RateLimiter::tooManyAttempts($addressKey, 1)) {
            $subscriber = NewsletterSubscriber::firstOrCreate(['email' => $this->email]);
            $subscriber->touch();

            try {
                Mail::to($subscriber->email)->send(new NewsletterConfirmation($subscriber));
            } catch (TransportExceptionInterface $e) {
                report($e);

                throw ValidationException::withMessages(['email' => __('newsletter.mail_failed')]);
            }

            RateLimiter::hit($addressKey, 600);
        }

        $this->sent = true;
    }

    public function privacyUrl(): ?string
    {
        $path = LegalText::TYPES['privacy'];

        return collect(LegalText::menu())->firstWhere('url', route('legal', $path))['url'] ?? null;
    }
}; ?>

<div class="mx-auto max-w-7xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('common.newsletter') }}</flux:heading>
        <flux:subheading>{{ __('newsletter.intro') }}</flux:subheading>
    </div>

    @if ($sent)
        <flux:text role="status">
            {{ __('newsletter.sent', ['email' => $email]) }}
        </flux:text>
    @else
        <form wire:submit="subscribe" class="space-y-6">
            <flux:input wire:model="email" type="email" :label="__('newsletter.email')" autocomplete="email" required />
            <div x-data="captcha" x-on:captcha-reset.window="reset" class="space-y-2">
                <div wire:ignore>
                    <altcha-widget
                        x-ref="widget"
                        x-on:statechange="update"
                        challenge="{{ route('newsletter.captcha') }}"
                        language="{{ app()->getLocale() }}"
                        auto="onfocus"
                        configuration="{{ json_encode(['hideFooter' => true, 'hideLogo' => true, 'humanInteractionSignature' => false]) }}"
                    ></altcha-widget>
                    <flux:text x-show="failed" x-cloak role="alert" class="mt-2 text-red-600 dark:text-red-400">{{ __('newsletter.captcha_failed') }}</flux:text>
                </div>
                <flux:error name="captcha" />
            </div>
            <flux:text size="sm">
                {{ __('newsletter.privacy_note') }}
                @if ($this->privacyUrl())
                    <flux:link :href="$this->privacyUrl()">{{ __('legal.privacy') }}</flux:link>
                @endif
            </flux:text>
            <flux:button type="submit" variant="primary" icon="mail">{{ __('newsletter.subscribe') }}</flux:button>
        </form>
    @endif
</div>
