<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WebNotifier
{
    private const KEEP_DAYS = 90;
    private const BELL_SIZE = 10;

    public static function push(int $userId, string $kind, string $title, string $url, ?string $body = null, ?string $dedupeKey = null): bool
    {
        return DB::table('notifications')->insertOrIgnore([
            'user_id' => $userId,
            'kind' => $kind,
            'title' => Str::limit($title, 252),
            'body' => $body === null ? null : Str::limit($body, 252),
            'url' => $url,
            'dedupe_key' => $dedupeKey,
            'created_at' => now('UTC'),
        ]) === 1;
    }

    public static function borrowRequest(object $borrowRequest, string $kind, ?string $reason = null): void
    {
        $id = (int) $borrowRequest->id;
        [$title, $body] = match ($kind) {
            'approved' => ["Phiếu #{$id} đã được duyệt", 'Hẹn nhận lúc '.LocalTime::format($borrowRequest->pickup_at)],
            'rejected' => ["Phiếu #{$id} bị từ chối", $reason],
            'due_soon' => ["Phiếu #{$id} sắp đến hạn trả", 'Hạn trả '.LocalTime::format($borrowRequest->due_at)],
            'overdue' => ["Phiếu #{$id} đã quá hạn trả", 'Hạn trả '.LocalTime::format($borrowRequest->due_at)],
        };
        self::push(
            (int) $borrowRequest->borrower_id,
            $kind,
            $title,
            route('personal.borrowing.show', $id, false),
            $body,
            "borrow-{$kind}-{$id}"
        );
    }

    public static function bell(int $userId): array
    {
        $items = DB::table('notifications')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(self::BELL_SIZE)
            ->select(['id', 'title', 'body', 'read_at', 'created_at'])
            ->selectSub(
                DB::table('notifications as unread')->selectRaw('COUNT(*)')->where('unread.user_id', $userId)->whereNull('unread.read_at'),
                'unread_count'
            )
            ->get();

        return ['items' => $items, 'unread' => (int) ($items->first()->unread_count ?? 0)];
    }

    public static function prune(Carbon $now): int
    {
        return DB::table('notifications')->where('created_at', '<', $now->copy()->subDays(self::KEEP_DAYS))->delete();
    }
}
