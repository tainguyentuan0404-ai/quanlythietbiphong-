<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BorrowNoticeMail extends Mailable
{
    private const SUBJECTS = [
        'approved' => 'Phiếu mượn đã được duyệt',
        'rejected' => 'Phiếu mượn bị từ chối',
        'due_soon' => 'Thiết bị sắp đến hạn trả',
        'overdue' => 'Thiết bị đã quá hạn trả',
    ];

    public function __construct(
        public string $kind,
        public object $borrowRequest,
        public array $items,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::SUBJECTS[$this->kind].' (phiếu #'.$this->borrowRequest->id.')');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.borrow-notice');
    }
}
