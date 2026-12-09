<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public int $ttlMinutes;

    public function __construct(
        public string $code,
        public string $purpose,
    ) {
        $this->ttlMinutes = (int) config('otp.ttl_minutes', 5);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Mã xác nhận');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp');
    }
}
