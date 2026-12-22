<?php

namespace App\Support;

use App\Mail\BorrowNoticeMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class BorrowNotifier
{
    public static function send(int $requestId, string $kind): bool
    {
        if (!config('notice.enabled')) {
            return false;
        }

        $borrowRequest = DB::table('borrow_requests as br')
            ->join('users as u', 'u.id', '=', 'br.borrower_id')
            ->where('br.id', $requestId)
            ->first(['br.id', 'br.pickup_at', 'br.due_at', 'br.rejection_reason', 'u.email', 'u.full_name', 'u.is_active']);
        $email = strtolower(trim((string) ($borrowRequest->email ?? '')));
        if ($email === '' || !$borrowRequest->is_active || preg_match((string) config('notice.skip_pattern'), $email) === 1) {
            return false;
        }

        $items = DB::table('borrow_request_items as bri')
            ->join('equipment_types as et', 'et.id', '=', 'bri.equipment_type_id')
            ->where('bri.request_id', $requestId)
            ->orderBy('et.name')
            ->get(['et.name', 'bri.quantity'])
            ->all();

        Mail::to($email)->send(new BorrowNoticeMail($kind, $borrowRequest, $items));

        return true;
    }

    public static function sendSafely(int $requestId, string $kind): void
    {
        try {
            self::send($requestId, $kind);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function remind(Carbon $now): int
    {
        $open = fn () => DB::table('borrow_requests as br')
            ->join('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->where('br.status', 'handed_over')
            ->where('h.status', 'handed_over')
            ->whereNull('rr.id');
        $groups = [
            'due_soon' => $open()
                ->where('br.due_at', '>', $now)
                ->where('br.due_at', '<=', $now->copy()->addHours((int) config('notice.due_soon_hours'))),
            'overdue' => $open()->where('br.due_at', '<=', $now),
        ];

        foreach ($groups as $kind => $query) {
            foreach ($query->clone()->get(['br.id', 'br.borrower_id', 'br.pickup_at', 'br.due_at']) as $borrowRequest) {
                WebNotifier::borrowRequest($borrowRequest, $kind);
            }
        }
        if (!config('notice.enabled')) {
            return 0;
        }

        $sent = 0;
        foreach ($groups as $kind => $query) {
            foreach ($query->pluck('br.id') as $id) {
                if (!DB::table('borrow_reminders')->insertOrIgnore(['request_id' => $id, 'kind' => $kind, 'sent_at' => $now])) {
                    continue;
                }
                try {
                    $sent += (int) self::send((int) $id, $kind);
                } catch (Throwable $e) {
                    DB::table('borrow_reminders')->where('request_id', $id)->where('kind', $kind)->delete();
                    report($e);
                }
            }
        }

        return $sent;
    }
}
