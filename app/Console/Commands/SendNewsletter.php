<?php

namespace App\Console\Commands;

use App\Mail\WeeklyNewsletter;
use App\Models\NewsletterSubscriber;
use App\Support\NewsletterIssue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

class SendNewsletter extends Command
{
    protected $signature = 'newsletter:send {--test= : Nur an diese Adresse schicken}';

    protected $description = 'Newsletter mit den Veranstaltungen der nächsten Woche verschicken';

    public function handle(): int
    {
        $issue = NewsletterIssue::nextWeek();
        $test = $this->option('test');

        if (is_string($test) && $test !== '') {
            Mail::to($test)->send(new WeeklyNewsletter($issue));
            $this->info("Testausgabe an {$test} verschickt.");

            return self::SUCCESS;
        }

        if (! config('calendar.newsletter.enabled')) {
            $this->warn('Der Newsletter ist nicht eingeschaltet (NEWSLETTER_ENABLED).');

            return self::SUCCESS;
        }

        if ($issue->events->isEmpty()) {
            $this->info('Keine Veranstaltungen in der nächsten Woche, nichts verschickt.');

            return self::SUCCESS;
        }

        $subscribers = NewsletterSubscriber::query()
            ->confirmed()
            ->where(fn ($q) => $q->whereNull('last_issue')->orWhere('last_issue', '<', $issue->key()));

        $sent = 0;
        $failed = 0;

        foreach ($subscribers->lazyById(100) as $subscriber) {
            try {
                Mail::to($subscriber->email)->send(new WeeklyNewsletter($issue, $subscriber));
            } catch (UnexpectedResponseException $e) {
                // Vom Mailserver abgelehnt, betrifft nur diese Adresse
                report($e);
                $failed++;

                continue;
            } catch (TransportExceptionInterface $e) {
                report($e);
                $this->error("Versand abgebrochen: {$e->getMessage()}");

                return self::FAILURE;
            }

            $subscriber->update(['last_issue' => $issue->key()]);
            $sent++;
        }

        $this->info("{$sent} verschickt, {$failed} fehlgeschlagen.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
