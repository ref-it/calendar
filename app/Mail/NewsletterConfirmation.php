<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NewsletterConfirmation extends Mailable
{
    public function __construct(public NewsletterSubscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Newsletter bestätigen / Confirm newsletter');
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.newsletter-confirmation',
            text: 'mail.newsletter-confirmation-text',
            with: ['url' => $this->subscriber->url()],
        );
    }
}
