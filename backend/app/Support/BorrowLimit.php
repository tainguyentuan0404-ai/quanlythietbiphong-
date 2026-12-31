<?php

namespace App\Support;

use App\Mail\BorrowLimitMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

final class BorrowLimit
{
    public static function term(Carbon $now): array
    {
        $local = $now->copy()->tz(LocalTime::ZONE);
        $starts = [];
        foreach ([$local->year - 1, $local->year, $local->year + 1] as $year) {
            foreach (config('borrowing.term_starts') as $monthDay) {
                $starts[] = Carbon::parse($year.'-'.$monthDay, LocalTime::ZONE)->startOfDay();
            }
        }
        usort($starts, fn ($a, $b) => $a <=> $b);
        $index = array_key_last(array_filter($starts, fn ($start) => $start->lte($local)));

        return [$starts[$index]->utc(), $starts[$index + 1]->utc()];
    }

    public static function violations(int $userId, Carbon $now): Collection
    {
        [$start, $end] = self::term($now);
        $hours = (int) config('borrowing.late_return_hours');
        $reopenedAt = self::reopenedAt($userId);
        $since = $reopenedAt ? Carbon::parse($reopenedAt, 'UTC') : null;

        return DB::table('borrow_requests as br')
            ->leftJoin('handovers as h', 'h.request_id', '=', 'br.id')
            ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
            ->where('br.borrower_id', $userId)
            ->where('br.due_at', '>=', $start)
            ->where('br.due_at', '<', $end)
            ->where(function ($case) use ($now, $hours, $since) {
                $case->where(function ($missed) use ($now, $since) {
                    $missed->whereNull('h.id')
                        ->where('br.due_at', '<', $now)
                        ->when($since, fn ($query) => $query->where('br.due_at', '>', $since))
                        ->where(function ($status) {
                            $status->where('br.status', 'approved')
                                ->orWhere(fn ($cancelled) => $cancelled->where('br.status', 'cancelled')
                                    ->whereExists(fn ($log) => $log->selectRaw('1')
                                        ->from('activity_logs as a')
                                        ->where('a.subject_type', 'borrow_request')
                                        ->whereColumn('a.subject_id', 'br.id')
                                        ->where('a.action', 'cancel')
                                        ->where('a.details_json->previous_status', 'approved')
                                        ->whereColumn('a.happened_at', '>', 'br.due_at')));
                        });
                })->orWhere(function ($late) use ($now, $hours, $since) {
                    $late->where('br.status', 'handed_over')
                        ->whereNotNull('h.id')
                        ->where('br.due_at', '<', $now->copy()->subHours($hours))
                        ->when($since, fn ($query) => $query->where('br.due_at', '>', $since->copy()->subHours($hours)))
                        ->where(fn ($return) => $return->whereNull('rr.id')
                            ->orWhereRaw('rr.requested_at > DATE_ADD(br.due_at, INTERVAL ? HOUR)', [$hours]));
                });
            })
            ->orderBy('br.due_at')
            ->orderBy('br.id')
            ->get(['br.id', 'br.due_at', 'h.id as handover_id', 'rr.id as return_id'])
            ->each(function ($row) {
                $row->label = match (true) {
                    $row->handover_id === null => 'Không đến lấy',
                    $row->return_id === null => 'Chưa trả',
                    default => 'Trả quá hạn',
                };
            });
    }

    public static function status(object $user, ?Carbon $now = null): array
    {
        $violations = self::violations((int) $user->id, $now ?? now('UTC'));
        $limit = (int) config('borrowing.violation_limit');

        return [
            'violations' => $violations,
            'count' => $violations->count(),
            'limit' => $limit,
            'blocked' => $violations->count() >= $limit && self::isBorrower((int) $user->id),
            'pending' => DB::table('borrow_appeals')->where('borrower_id', $user->id)->where('status', 'pending')->exists(),
        ];
    }

    public static function assertCanCreate(object $user): void
    {
        $status = self::status($user);
        if ($status['blocked']) {
            throw ValidationException::withMessages(['limit' => "Bạn đã vi phạm hạn mượn {$status['count']} lần trong học kỳ này nên chưa tạo được phiếu mới."]);
        }
        $debtRequestIds = self::openDebtRequestIds((int) $user->id);
        if ($debtRequestIds !== []) {
            throw ValidationException::withMessages(['limit' => self::debtMessage($debtRequestIds)]);
        }
    }

    public static function openDebtRequestIds(int $userId): array
    {
        return DB::table('borrow_requests as br')
            ->where('br.borrower_id', $userId)
            ->whereExists(fn ($debt) => BorrowRequestScopes::openDebtExists($debt))
            ->orderBy('br.id')
            ->pluck('br.id')
            ->all();
    }

    public static function debtMessage(array $requestIds): string
    {
        return 'Bạn còn nợ thiết bị ở phiếu #'.implode(', #', $requestIds).' nên chưa tạo được phiếu mới.';
    }

    public static function decide(int $appealId, int $staffId, bool $approved, ?string $note): void
    {
        $borrowerId = DB::transaction(function () use ($appealId, $staffId, $approved, $note): int {
            $appeal = DB::table('borrow_appeals')->where('id', $appealId)->lockForUpdate()->first();
            abort_unless($appeal, 404);
            if ($appeal->status !== 'pending') {
                throw ValidationException::withMessages(['appeal' => 'Đơn này đã được xử lý.']);
            }
            $now = now('UTC');
            DB::table('borrow_appeals')->where('id', $appealId)->update([
                'status' => $approved ? 'approved' : 'rejected',
                'decided_by' => $staffId,
                'decision_note' => $note,
                'decided_at' => $now,
            ]);
            ActivityLog::record($staffId, 'borrow_appeal', $appealId, $approved ? 'approve' : 'reject', ['note' => $note], $now);
            self::pushDecision((int) $appeal->borrower_id, $appealId, $approved, $note);

            return (int) $appeal->borrower_id;
        });
        MailQueue::push('limit', [$borrowerId, $approved ? 'appeal_approved' : 'appeal_rejected', $note]);
    }

    public static function reopen(int $borrowerId, int $staffId): void
    {
        $pendingId = DB::transaction(function () use ($borrowerId, $staffId): ?int {
            $user = DB::table('users')->where('id', $borrowerId)->lockForUpdate()->first(['id']);
            abort_unless($user, 404);
            if (!self::status($user)['blocked']) {
                throw ValidationException::withMessages(['reopen' => 'Tài khoản không bị chặn mượn.']);
            }
            $pendingId = DB::table('borrow_appeals')->where('borrower_id', $borrowerId)->where('status', 'pending')->value('id');
            if ($pendingId !== null) {
                return (int) $pendingId;
            }
            $now = now('UTC');
            $id = DB::table('borrow_appeals')->insertGetId([
                'borrower_id' => $borrowerId,
                'reason' => 'Quản lý mở lại',
                'status' => 'approved',
                'decided_by' => $staffId,
                'created_at' => $now,
                'decided_at' => $now,
            ]);
            ActivityLog::record($staffId, 'borrow_appeal', $id, 'reopen', [], $now);
            self::pushDecision($borrowerId, $id, true, null);

            return null;
        });
        if ($pendingId !== null) {
            self::decide($pendingId, $staffId, true, null);

            return;
        }
        MailQueue::push('limit', [$borrowerId, 'appeal_approved', null]);
    }

    public static function notifyBlocked(Carbon $now): int
    {
        [$start, $end] = self::term($now);
        $candidates = DB::table('borrow_requests as br')
            ->join('users as u', 'u.id', '=', 'br.borrower_id')
            ->join('roles as r', 'r.id', '=', 'u.role_id')
            ->where('r.code', 'borrower')
            ->where('u.is_active', true)
            ->where('br.due_at', '>=', $start)
            ->where('br.due_at', '<', $now)
            ->groupBy('br.borrower_id')
            ->havingRaw('COUNT(*) >= ?', [(int) config('borrowing.violation_limit')])
            ->pluck('br.borrower_id');

        $told = 0;
        foreach ($candidates as $userId) {
            $status = self::status((object) ['id' => $userId], $now);
            if (!$status['blocked']) {
                continue;
            }
            $key = 'blocked-'.$userId.'-'.substr(hash('sha256', $start->toDateString().'|'.self::reopenedAt((int) $userId)), 0, 16);
            $created = WebNotifier::push(
                (int) $userId,
                'borrow_blocked',
                'Bạn chưa tạo được phiếu mượn mới',
                route('appeals.create', [], false),
                "Đã vi phạm hạn mượn {$status['count']} lần trong học kỳ này.",
                $key
            );
            if ($created) {
                self::mail((int) $userId, 'borrow_blocked', null);
                $told++;
            }
        }

        return $told;
    }

    private static function reopenedAt(int $userId): ?string
    {
        return DB::table('borrow_appeals')->where('borrower_id', $userId)->where('status', 'approved')->max('decided_at');
    }

    private static function isBorrower(int $userId): bool
    {
        return DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('u.id', $userId)->where('r.code', 'borrower')->exists();
    }

    private static function pushDecision(int $borrowerId, int $appealId, bool $approved, ?string $note): void
    {
        WebNotifier::push(
            $borrowerId,
            $approved ? 'appeal_approved' : 'appeal_rejected',
            $approved ? 'Bạn đã được mở lại quyền mượn' : 'Đơn xin mở tài khoản bị từ chối',
            $approved ? route('borrower.home', [], false) : route('appeals.create', [], false),
            $note,
            'appeal-'.$appealId
        );
    }

    public static function mail(int $userId, string $kind, ?string $note): void
    {
        if (!config('notice.enabled')) {
            return;
        }
        $user = DB::table('users')->where('id', $userId)->where('is_active', true)->first(['email', 'full_name']);
        $email = strtolower(trim((string) ($user->email ?? '')));
        if ($email === '' || preg_match((string) config('notice.skip_pattern'), $email) === 1) {
            return;
        }
        try {
            Mail::to($email)->send(new BorrowLimitMail($kind, $user->full_name, $note));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
