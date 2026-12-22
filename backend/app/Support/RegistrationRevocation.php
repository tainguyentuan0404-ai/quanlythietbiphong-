<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class RegistrationRevocation
{
    public static function usage(int $userId): array
    {
        $references = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
             WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'users' AND TABLE_NAME NOT IN ('registration_invitations', 'notifications')"
        );
        $hasHistory = false;
        foreach ($references as $reference) {
            if (DB::table($reference->t)->where($reference->c, $userId)->exists()) {
                $hasHistory = true;
                break;
            }
        }
        $openBorrowings = DB::table('borrow_requests as br')
            ->where('br.borrower_id', $userId)
            ->where(function ($query) {
                $query->whereIn('br.status', ['submitted', 'approved'])
                    ->orWhere(function ($handedOver) {
                        $handedOver->where('br.status', 'handed_over')
                            ->whereNotExists(function ($returned) {
                                $returned->from('handovers as h')
                                    ->join('return_records as rr', 'rr.handover_id', '=', 'h.id')
                                    ->whereColumn('h.request_id', 'br.id')
                                    ->where('rr.status', 'confirmed');
                            });
                    });
            })
            ->count();

        return ['history' => $hasHistory, 'open_borrowings' => $openBorrowings];
    }

    public static function revoke(int $invitationId, int $expectedUserId, int $staffId): ?array
    {
        return DB::transaction(function () use ($invitationId, $expectedUserId, $staffId) {
            $invitation = DB::table('registration_invitations')->where('id', $invitationId)->lockForUpdate()->first();
            if (!$invitation || (int) $invitation->user_id !== $expectedUserId) {
                return null;
            }
            $user = DB::table('users as u')
                ->join('roles as r', 'r.id', '=', 'u.role_id')
                ->where('u.id', $expectedUserId)
                ->where('r.code', 'borrower')
                ->lockForUpdate()
                ->select('u.id', 'u.login', 'u.full_name')
                ->first();
            if (!$user) {
                return null;
            }
            $usage = self::usage($user->id);

            DB::table('registration_invitations')->where('id', $invitation->id)->update(['user_id' => null, 'used_at' => null]);
            if ($usage['history']) {
                DB::table('users')->where('id', $user->id)->update(['is_active' => false, 'email' => null]);
            } else {
                DB::table('users')->where('id', $user->id)->delete();
            }
            DB::table('activity_logs')->insert([
                'actor_id' => $staffId,
                'subject_type' => 'user',
                'subject_id' => $user->id,
                'action' => $usage['history'] ? 'registration_lock' : 'registration_delete',
                'details_json' => json_encode([
                    'email' => $invitation->email,
                    'school_code' => $invitation->school_code,
                    'login' => $user->login,
                    'open_borrowings' => $usage['open_borrowings'],
                ], JSON_UNESCAPED_UNICODE),
                'happened_at' => now(),
            ]);

            return ['history' => $usage['history'], 'open_borrowings' => $usage['open_borrowings'], 'login' => $user->login, 'full_name' => $user->full_name, 'email' => $invitation->email];
        });
    }
}
