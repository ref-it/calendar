<?php

namespace App\Support\Csp;

use App\Support\MonitorWebsocket;
use Spatie\Csp\Directive;
use Spatie\Csp\Keyword;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

/**
 * Skripte laufen nur vom eigenen Host oder mit der Nonce der Anfrage. Ohne
 * 'unsafe-eval', weil Livewire CSP-sicher läuft (config/livewire.php: csp_safe).
 * Inline-Styles brauchen Flux, Livewire und FullCalendar.
 */
class CalendarPolicy implements Preset
{
    public function configure(Policy $policy): void
    {
        $external = $this->externalHosts();

        $policy
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::SCRIPT, Keyword::SELF)
            ->addNonce(Directive::SCRIPT)
            ->add(Directive::STYLE, [Keyword::SELF, Keyword::UNSAFE_INLINE])
            ->add(Directive::IMG, [Keyword::SELF, 'data:', 'blob:', ...$external])
            ->add(Directive::FONT, [Keyword::SELF, 'data:', ...$external])
            ->add(Directive::CONNECT, [Keyword::SELF, ...$external, ...array_filter([MonitorWebsocket::origin()])])
            ->add(Directive::WORKER, [Keyword::SELF, 'blob:'])
            ->add(Directive::FRAME, Keyword::SELF)
            ->add(Directive::FRAME_ANCESTORS, Keyword::NONE)
            ->add(Directive::FORM_ACTION, Keyword::SELF)
            ->add(Directive::BASE, Keyword::SELF)
            ->add(Directive::OBJECT, Keyword::NONE);
    }

    /** @return list<string> */
    private function externalHosts(): array
    {
        /** @var list<string> $hosts */
        $hosts = config('calendar.csp_hosts', []);

        return array_values(array_unique(array_filter(array_map(
            fn (string $url) => $this->origin($url),
            [(string) config('calendar.map_style'), ...$hosts],
        ))));
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
