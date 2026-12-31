<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class BorrowRequestStatus
{
    public static function apply(object $borrowRequest, Carbon $now): void
    {
        $dueAt = Carbon::parse($borrowRequest->due_at, 'UTC');
        $requestedAt = $borrowRequest->return_requested_at
            ? Carbon::parse($borrowRequest->return_requested_at, 'UTC')
            : null;
        $borrowRequest->return_requested_on_time = $borrowRequest->return_status === 'requested'
            && $requestedAt !== null
            && $requestedAt->lte($dueAt);
        $borrowRequest->is_overdue = $borrowRequest->status === 'handed_over'
            && $borrowRequest->return_status !== 'confirmed'
            && $dueAt->lt($now)
            && !$borrowRequest->return_requested_on_time;
        $borrowRequest->overdue_duration = $borrowRequest->is_overdue
            ? self::formatOverdueDuration($dueAt, $now)
            : null;

        $borrowRequest->has_debt = $borrowRequest->debt_due_date !== null && $borrowRequest->debt_settled_at === null;
        $borrowRequest->debt_overdue = $borrowRequest->has_debt
            && $borrowRequest->debt_due_date < $now->copy()->tz(LocalTime::ZONE)->toDateString();

        if ($borrowRequest->has_debt) {
            $borrowRequest->status_label = $borrowRequest->debt_overdue ? 'Quá hạn nợ' : 'Còn nợ thiết bị';
            $borrowRequest->badge_tone = $borrowRequest->debt_overdue ? 'overdue' : 'pending';
            return;
        }
        if ($borrowRequest->return_status === 'confirmed') {
            $borrowRequest->status_label = 'Đã trả';
            $borrowRequest->badge_tone = 'returned';
            return;
        }
        if ($borrowRequest->is_overdue && $borrowRequest->return_status === 'requested') {
            $borrowRequest->status_label = 'Quá hạn (chờ tiếp nhận trả)';
            $borrowRequest->badge_tone = 'overdue';
            return;
        }
        if ($borrowRequest->is_overdue) {
            $borrowRequest->status_label = 'Quá hạn';
            $borrowRequest->badge_tone = 'overdue';
            return;
        }
        if ($borrowRequest->return_status === 'requested') {
            $borrowRequest->status_label = $borrowRequest->return_requested_on_time
                ? 'Chờ tiếp nhận trả (đúng hạn)'
                : 'Chờ tiếp nhận trả thiết bị';
            $borrowRequest->badge_tone = 'returning';
            return;
        }

        $borrowRequest->status_label = [
            'submitted' => 'Chờ duyệt',
            'approved' => 'Đã duyệt, chờ nhận',
            'rejected' => 'Đã từ chối',
            'cancelled' => 'Đã hủy',
        ][$borrowRequest->status] ?? 'Đang mượn';

        $borrowRequest->badge_tone = [
            'submitted' => 'pending',
            'approved' => 'approved',
            'handed_over' => 'active',
            'rejected' => 'muted',
            'cancelled' => 'muted',
        ][$borrowRequest->status] ?? 'active';
    }

    public static function formatOverdueDuration(Carbon $dueAt, Carbon $now): string
    {
        $minutes = max(1, (int) ceil(($now->getTimestamp() - $dueAt->getTimestamp()) / 60));
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $remainingMinutes = $minutes % 60;

        if ($days > 0) {
            return $days.' ngày'.($hours > 0 ? ' '.$hours.' giờ' : '');
        }
        if ($hours > 0) {
            return $hours.' giờ'.($remainingMinutes > 0 ? ' '.$remainingMinutes.' phút' : '');
        }

        return $remainingMinutes.' phút';
    }
}
