<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordChangedMail extends Mailable
{
    public function __construct(
        public string $role = 'customer',
        public bool $resetByOwner = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pemberitahuan keamanan GeCe Sablon',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.password-changed',
        );
    }
}
