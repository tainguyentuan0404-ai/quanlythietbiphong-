<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

class TemporaryPasswordMail extends Mailable
{
    public function __construct(
        public string $fullName,
        public string $login,
        #[SensitiveParameter] public string $password,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Mật khẩu tạm');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.temporary-password');
    }
}
