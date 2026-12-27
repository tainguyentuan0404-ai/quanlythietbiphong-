<?php

namespace App\Support;

use App\Jobs\SendMail;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class MailQueue
{
    public const QUEUE = 'mail';

    private const HEARTBEAT = 'mail-worker';

    public static function push(string $kind, array $arguments, ?int $ttlMinutes = null): void
    {
        $job = new SendMail($kind, $arguments, $ttlMinutes === null ? null : now()->addMinutes($ttlMinutes)->getTimestamp());

        if (self::alive()) {
            try {
                app('queue')->connection('database')->pushOn(self::QUEUE, $job);

                return;
            } catch (Throwable $e) {
                report($e);
            }
        }

        defer(fn () => $job->handle())->always();
    }

    public static function alive(): bool
    {
        return Cache::has(self::HEARTBEAT);
    }

    public static function beat(): void
    {
        Cache::put(self::HEARTBEAT, true, 20);
    }

    public static function stop(): void
    {
        Cache::forget(self::HEARTBEAT);
    }
}
