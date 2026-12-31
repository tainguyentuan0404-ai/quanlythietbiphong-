<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BorrowLimitMail extends Mailable
{
    private const SUBJECTS = [
        'borrow_blocked' => 'Tạm dừng quyền mượn thiết bị',
        'appeal_approved' => 'Đã mở lại quyền mượn thiết bị',
        'appeal_rejected' => 'Đơn xin mở tài khoản bị từ chối',
    ];

    public function __construct(
        public string $kind,
        public string $fullName,
        public ?string $note,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECTS[$this->kind]);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.borrow-limit');
    }
}
