<?php

namespace App\Mail;

use App\Models\EmailOtp;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OtpMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly string $purpose,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kode verifikasi GeCe Sablon',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.otp',
        );
    }
}
