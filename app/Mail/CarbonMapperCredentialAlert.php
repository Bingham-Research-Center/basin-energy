<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CarbonMapperCredentialAlert extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $messageText,
        public bool $expired
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->expired
                ? 'Carbon Mapper API Credentials Expired'
                : 'Carbon Mapper API Credentials Expiring Soon',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.carbon-mapper-credential-alert',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
