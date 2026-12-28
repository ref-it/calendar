<?php

use App\Mail\NewsletterConfirmation;
use App\Models\LegalText;
use App\Models\NewsletterSubscriber;
use App\Support\Captcha;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

new #[Layout('components.layouts.public'), Title('Newsletter')] class extends Component {
    public string $email = '';

    public string $captcha = '';

    public bool $sent = false;

    public function subscribe(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->validate(['email' => NewsletterSubscriber::EMAIL_RULES], [], ['email' => 'E-Mail-Adresse']);

        $solution = $this->captcha;
        $this->reset('captcha');
        $this->dispatch('captcha-reset');

        if (! app(Captcha::class)->verify($solution)) {
            throw ValidationException::withMessages(['captcha' => __('Bitte bestätige, dass du kein Roboter bist.')]);
        }

        if (! RateLimiter::attempt('newsletter-ip:'.request()->ip(), 5, fn () => true, 600)) {
            throw ValidationException::withMessages(['email' => __('Zu viele Anmeldungen. Bitte versuche es später noch einmal.')]);
        }

        $addressKey = 'newsletter-address:'.sha1($this->email);

        if (! RateLimiter::tooManyAttempts($addressKey, 1)) {
            $subscriber = NewsletterSubscriber::firstOrCreate(['email' => $this->email]);
            $subscriber->touch();

            try {
                Mail::to($subscriber->email)->send(new NewsletterConfirmation($subscriber));
            } catch (TransportExceptionInterface $e) {
                report($e);

                throw ValidationException::withMessages(['email' => __('Die E-Mail konnte nicht verschickt werden. Bitte versuche es später noch einmal.')]);
            }

            RateLimiter::hit($addressKey, 600);
        }

        $this->sent = true;
    }

    public function privacyUrl(): ?string
    {
        $path = LegalText::TYPES['privacy'][1];

        return collect(LegalText::menu())->firstWhere('url', route('legal', $path))['url'] ?? null;
    }
}; ?>

<div class="mx-auto max-w-7xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Newsletter') }}</flux:heading>
        <flux:subheading>{{ __('Erhalte die Veranstaltungen der nächsten Woche jeden Sonntag per E-Mail.') }}</flux:subheading>
    </div>

    @if ($sent)
        <flux:text role="status">
            {{ __('Wir haben eine E-Mail an :email geschickt. Öffne den Link darin, um die Anmeldung zu bestätigen.', ['email' => $email]) }}
        </flux:text>
    @else
        <form wire:submit="subscribe" class="space-y-6">
            <flux:input wire:model="email" type="email" :label="__('E-Mail-Adresse')" autocomplete="email" required />
            <div x-data="captcha" x-on:captcha-reset.window="reset" class="space-y-2">
                <div wire:ignore>
                    <altcha-widget
                        x-ref="widget"
                        x-on:statechange="update"
                        challenge="{{ route('newsletter.captcha') }}"
                        language="de"
                        auto="onfocus"
                        configuration="{{ json_encode(['hideFooter' => true, 'hideLogo' => true, 'humanInteractionSignature' => false]) }}"
                    ></altcha-widget>
                    <flux:text x-show="failed" x-cloak class="text-red-600 dark:text-red-400">{{ __('Das Captcha konnte nicht geladen werden. Bitte lade die Seite neu.') }}</flux:text>
                </div>
                <flux:error name="captcha" />
            </div>
            <flux:text size="sm">
                {{ __('Die Adresse wird nur für den Newsletter gespeichert und beim Abmelden gelöscht. Abmelden kannst du dich jederzeit über den Link in jeder Ausgabe.') }}
                @if ($this->privacyUrl())
                    <flux:link :href="$this->privacyUrl()">{{ __('Datenschutzerklärung') }}</flux:link>
                @endif
            </flux:text>
            <flux:button type="submit" variant="primary" icon="mail">{{ __('Anmelden') }}</flux:button>
        </form>
    @endif
</div>
