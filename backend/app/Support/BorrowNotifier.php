<?php

namespace App\Support;

use App\Mail\BorrowNoticeMail;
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
}
