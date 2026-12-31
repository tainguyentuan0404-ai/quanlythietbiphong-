<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use App\Support\BorrowLimit;
use App\Support\WebNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BorrowAppealController
{
    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $status = BorrowLimit::status($user);
        if (!$status['blocked']) {
            return redirect()->route('borrower.home');
        }

        return view('borrower.appeal', [
            'limitStatus' => $status,
            'appeals' => DB::table('borrow_appeals')->where('borrower_id', $user->id)->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->canAccessBorrowing(), 403);
        $data = $request->validate(['reason' => 'required|string|max:1000'], [
            'reason.required' => 'Nhập lý do xin mở tài khoản.',
            'reason.max' => 'Lý do tối đa 1000 ký tự.',
        ]);

        DB::transaction(function () use ($user, $data) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first(['id']);
            $status = BorrowLimit::status($user);
            if (!$status['blocked']) {
                throw ValidationException::withMessages(['reason' => 'Tài khoản không bị chặn mượn.']);
            }
            if ($status['pending']) {
                throw ValidationException::withMessages(['reason' => 'Bạn đã có một đơn đang chờ xử lý.']);
            }
            $now = now('UTC');
            $id = DB::table('borrow_appeals')->insertGetId(['borrower_id' => $user->id, 'reason' => $data['reason'], 'status' => 'pending', 'created_at' => $now]);
            ActivityLog::record($user->id, 'borrow_appeal', $id, 'submit', [], $now);
            $staffIds = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.code', 'staff')->where('u.is_active', true)->pluck('u.id');
            foreach ($staffIds as $staffId) {
                WebNotifier::push((int) $staffId, 'appeal_submitted', 'Đơn xin mở tài khoản', route('appeals.index', [], false), $user->full_name, "appeal-{$id}-staff-{$staffId}");
            }
        });

        return redirect()->route('appeals.create')->with('status', 'Đã gửi đơn xin mở tài khoản.');
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $appeals = DB::table('borrow_appeals as a')
            ->join('users as u', 'u.id', '=', 'a.borrower_id')
            ->leftJoin('users as d', 'd.id', '=', 'a.decided_by')
            ->orderByRaw("CASE WHEN a.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('a.id')
            ->select(['a.*', 'u.full_name', 'u.login', 'd.full_name as decided_by_name'])
            ->paginate(20);
        $appeals->getCollection()->each(function ($appeal) {
            $appeal->violations = $appeal->status === 'pending' ? BorrowLimit::violations((int) $appeal->borrower_id, now('UTC')) : collect();
        });

        return view('borrowing.appeals', ['appeals' => $appeals]);
    }

    public function decide(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'note' => 'nullable|required_if:decision,rejected|string|max:500',
        ], [
            'decision.required' => 'Chọn duyệt hoặc từ chối.',
            'decision.in' => 'Chọn duyệt hoặc từ chối.',
            'note.required_if' => 'Nhập lý do từ chối đơn.',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
        ]);
        $approved = $data['decision'] === 'approved';
        BorrowLimit::decide($id, (int) $request->user()->id, $approved, $data['note'] ?? null);

        return redirect()->route('appeals.index')->with('status', $approved ? 'Đã mở lại quyền mượn.' : 'Đã từ chối đơn.');
    }
}
