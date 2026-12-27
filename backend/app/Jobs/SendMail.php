<?php

namespace App\Jobs;

use App\Support\BorrowLimit;
use App\Support\BorrowNotifier;
use App\Support\Otp\OtpMailer;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class SendMail implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        private readonly string $kind,
        private readonly array $arguments,
        private readonly ?int $expiresAt = null,
    ) {
    }

    public function handle(): void
    {
        if ($this->expiresAt !== null && now()->getTimestamp() > $this->expiresAt) {
            return;
        }

        try {
            match ($this->kind) {
                'otp' => OtpMailer::send(...$this->arguments),
                'borrow' => BorrowNotifier::send(...$this->arguments),
                'limit' => BorrowLimit::mail(...$this->arguments),
            };
        } catch (Throwable $e) {
            report($e);
        }
    }
}
