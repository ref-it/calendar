<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Support\NewsletterIssue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class WeeklyNewsletter extends Mailable
{
    public function __construct(
        public NewsletterIssue $issue,
        public ?NewsletterSubscriber $subscriber = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->issue->title('de'));
    }

    public function headers(): Headers
    {
        return new Headers(text: ! $this->subscriber?->can_unsubscribe ? [] : [
            'List-Unsubscribe' => '<'.$this->subscriber->url('newsletter.unsubscribe').'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.newsletter',
            text: 'mail.newsletter-text',
            with: ['unsubscribeUrl' => $this->subscriber?->can_unsubscribe ? $this->subscriber->url() : null],
        );
    }
}
