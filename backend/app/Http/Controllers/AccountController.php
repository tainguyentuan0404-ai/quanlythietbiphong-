<?php

namespace App\Http\Controllers;

use App\Mail\TemporaryPasswordMail;
use App\Support\ActivityLog;
use App\Support\BorrowLimit;
use App\Support\BorrowRequestStatus;
use App\Support\InvitationIssuer;
use App\Support\Otp\OtpService;
use App\Support\RegistrationRevocation;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountController
{
    private const TYPES = ['student' => 'Sinh viên', 'lecturer' => 'Giảng viên'];

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filter = $request->validate(['q' => 'nullable|string|max:254', 'tab' => 'nullable|in:student,lecturer', 'status' => 'nullable|in:pending,active,locked']);
        $tab = $filter['tab'] ?? 'student';
        $rows = DB::table('registration_invitations as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.user_id')
            ->select('i.id', 'i.school_code', 'i.email', 'i.account_type', 'i.used_at', 'u.full_name', 'u.login', 'u.is_active')
            ->where('i.account_type', $tab)
            ->orderBy('i.school_code');
        if (isset($filter['q'])) {
            $q = trim($filter['q']);
            $rows->where(function ($query) use ($q) {
                $query->whereLike('u.full_name', '%'.$q.'%')
                    ->orWhereLike('i.school_code', '%'.$q.'%')
                    ->orWhereLike('i.email', '%'.$q.'%');
            });
        }
        $status = $filter['status'] ?? null;
        if ($status === 'pending') {
            $rows->whereNull('u.id');
        } elseif ($status !== null) {
            $rows->whereNotNull('u.id')->where('u.is_active', $status === 'active');
        }

        return view('accounts.index', ['rows' => $rows->paginate(20)->withQueryString(), 'tab' => $tab, 'status' => $status]);
    }

    public function show(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $invitation = DB::table('registration_invitations')->where('id', $id)->first();
        abort_unless($invitation, 404);
        $user = $invitation->user_id ? DB::table('users')->where('id', $invitation->user_id)->first() : null;

        $data = [
            'invitation' => $invitation,
            'user' => $user,
            'usage' => $user ? RegistrationRevocation::usage((int) $user->id) + [
                'borrow_requests' => DB::table('borrow_requests')->where('borrower_id', $user->id)->count(),
            ] : null,
            'limitStatus' => $user ? BorrowLimit::status($user) : null,
            'registeredAt' => $invitation->used_at ? Carbon::parse($invitation->used_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : null,
        ];

        return view($request->ajax() ? 'accounts._detail' : 'accounts.show', $data);
    }

    public function revoke(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'return_tab' => 'nullable|in:student,lecturer',
            'return_q' => 'nullable|string|max:254',
            'return_status' => 'nullable|in:pending,active,locked',
        ]);
        $back = isset($data['return_tab'])
            ? redirect()->route('accounts.index', array_filter(['tab' => $data['return_tab'], 'q' => $data['return_q'] ?? null, 'status' => $data['return_status'] ?? null]))
            : redirect()->route('accounts.show', $id);
        $result = RegistrationRevocation::revoke($id, (int) $data['user_id'], (int) $request->user()->id);
        if ($result === null) {
            return $back->withErrors(['user_id' => 'Suất này vừa thay đổi hoặc không phải tài khoản người mượn. Xem lại rồi thử lại.']);
        }

        $message = $result['history']
            ? "Đã khóa tài khoản {$result['full_name']}, giữ phiếu cũ và mở lại Gmail {$result['email']}."
            : "Đã xóa tài khoản {$result['full_name']} và mở lại Gmail {$result['email']}.";
        if ($result['open_borrowings'] > 0) {
            $message .= " Tài khoản cũ còn {$result['open_borrowings']} phiếu đang mở, cần xử lý riêng.";
        }

        return $back->with('status', $message);
    }

    public function toggle(Request $request, int $id)
    {
        $user = $this->borrowerOf($request, $id);
        DB::table('users')->where('id', $user->id)->update(['is_active' => !$user->is_active]);
        ActivityLog::record($request->user()->id, 'user', (int) $user->id, $user->is_active ? 'lock' : 'unlock', [], now('UTC'));

        return $this->backFromManage($request, $id)->with('status', $user->is_active ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
    }

    public function rename(Request $request, int $id)
    {
        $user = $this->borrowerOf($request, $id);
        $data = $request->validate(['full_name' => 'required|string|max:255'], ['full_name.required' => 'Vui lòng nhập họ tên.']);
        DB::table('users')->where('id', $user->id)->update($data);
        ActivityLog::record($request->user()->id, 'user', (int) $user->id, 'rename', ['before' => $user->full_name, 'after' => $data['full_name']], now('UTC'));

        return $this->backFromManage($request, $id)->with('status', 'Đã cập nhật họ tên.');
    }

    public function resetPassword(Request $request, int $id)
    {
        $user = $this->borrowerOf($request, $id);
        $back = $this->backFromManage($request, $id);
        $email = strtolower(trim((string) $user->email));
        $problem = match (true) {
            !$user->is_active => 'Mở khóa tài khoản trước khi đặt lại mật khẩu.',
            $email === '' => 'Tài khoản chưa có Gmail.',
            preg_match((string) config('notice.skip_pattern'), $email) === 1 => 'Gmail của tài khoản này không nhận được thư.',
            default => null,
        };
        if ($problem !== null) {
            return $back->withErrors(['password_reset' => $problem]);
        }

        try {
            DB::transaction(function () use ($request, $user, $email): void {
                $password = $this->temporaryPassword();
                DB::table('users')->where('id', $user->id)->update([
                    'password_hash' => Hash::make($password),
                    'must_change_password' => true,
                ]);
                ActivityLog::record($request->user()->id, 'user', (int) $user->id, 'password_reset', [], now('UTC'));
                Mail::to($email)->send(new TemporaryPasswordMail($user->full_name, $user->login, $password));
            });
        } catch (Throwable $e) {
            report($e);

            return $back->withErrors(['password_reset' => 'Chưa gửi được thư nên mật khẩu cũ vẫn giữ nguyên. Thử lại sau.']);
        }

        return $back->with('status', 'Đã gửi mật khẩu tạm tới '.$email.'.');
    }

    public function reopen(Request $request, int $id)
    {
        $user = $this->borrowerOf($request, $id);
        $back = $this->backFromManage($request, $id);
        try {
            BorrowLimit::reopen((int) $user->id, (int) $request->user()->id);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        return $back->with('status', 'Đã mở lại quyền mượn.');
    }

    private function temporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $password = '';
        for ($i = 0; $i < 12; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }

    private function backFromManage(Request $request, int $id)
    {
        $data = $request->validate([
            'return_tab' => 'nullable|in:student,lecturer',
            'return_q' => 'nullable|string|max:254',
            'return_status' => 'nullable|in:pending,active,locked',
        ]);

        return isset($data['return_tab'])
            ? redirect()->route('accounts.index', array_filter(['tab' => $data['return_tab'], 'q' => $data['return_q'] ?? null, 'status' => $data['return_status'] ?? null]))
            : redirect()->route('accounts.show', $id);
    }

    private function borrowerOf(Request $request, int $invitationId): object
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $user = DB::table('registration_invitations as i')
            ->join('users as u', 'u.id', '=', 'i.user_id')
            ->join('roles as r', 'r.id', '=', 'u.role_id')
            ->where('i.id', $invitationId)
            ->where('r.code', 'borrower')
            ->first(['u.id', 'u.login', 'u.email', 'u.full_name', 'u.is_active']);
        abort_unless($user, 404);

        return $user;
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $invitation = DB::table('registration_invitations')->where('user_id', $user->id)->first();
        $group = $invitation
            ? self::TYPES[$invitation->account_type] ?? $invitation->account_type
            : ($user->canManageEquipment() ? 'Nhân viên phụ trách' : 'Người mượn');
        $registeredAt = $invitation?->used_at
            ? Carbon::parse($invitation->used_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i')
            : null;
        $borrowStats = null;
        $recentRequests = collect();
        if ($user->canAccessBorrowing()) {
            $nowUtc = Carbon::now('UTC');
            $requests = DB::table('borrow_requests as br')
                ->leftJoin('handovers as h', 'h.request_id', '=', 'br.id')
                ->leftJoin('return_records as rr', 'rr.handover_id', '=', 'h.id')
                ->leftJoin('borrow_debts as bd', 'bd.return_record_id', '=', 'rr.id')
                ->where('br.borrower_id', $user->id)
                ->orderByDesc('br.submitted_at')
                ->orderByDesc('br.id')
                ->get(['br.id', 'br.status', 'br.due_at', 'rr.status as return_status', 'rr.requested_at as return_requested_at', 'bd.due_date as debt_due_date', 'bd.settled_at as debt_settled_at'])
                ->each(fn ($row) => BorrowRequestStatus::apply($row, $nowUtc));
            $borrowStats = [
                'active' => $requests->where('status', 'handed_over')->where('return_status', '!=', 'confirmed')->count(),
                'pending' => $requests->whereIn('status', ['submitted', 'approved'])->count(),
                'total' => $requests->count(),
                'overdue' => $requests->where('is_overdue', true)->count(),
            ];
            $recentRequests = $requests->take(3)->values();
            $items = DB::table('borrow_request_items as bri')
                ->join('equipment_types as et', 'et.id', '=', 'bri.equipment_type_id')
                ->whereIn('bri.request_id', $recentRequests->pluck('id'))
                ->orderBy('bri.id')
                ->get(['bri.request_id', 'et.name', 'bri.quantity'])
                ->groupBy('request_id');
            $recentRequests->each(function ($row) use ($items) {
                $lines = $items->get($row->id, collect());
                $first = $lines->first();
                $extra = $lines->count() - 1;
                $row->items_summary = $first
                    ? $first->name.' × '.((int) $first->quantity).($extra > 0 ? ' (+'.$extra.' loại khác)' : '')
                    : null;
                $row->due_display = Carbon::parse($row->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i');
            });
        }

        return view('account.profile', [
            'user' => $user,
            'invitation' => $invitation,
            'group' => $group,
            'registeredAt' => $registeredAt,
            'borrowStats' => $borrowStats,
            'recentRequests' => $recentRequests,
            'borrowingRoutePrefix' => 'personal.borrowing.',
            'maintenanceRoutePrefix' => 'personal.maintenance.',
        ]);
    }

    public function forcePassword(Request $request)
    {
        return $request->user()->must_change_password
            ? view('account.force-password')
            : redirect()->route('account.show');
    }

    public function updatePassword(Request $request, OtpService $otp)
    {
        $user = $request->user();
        $forced = (bool) $user->must_change_password;
        if (!$forced && config('otp.required', true) && filled($user->email)) {
            return $this->updatePasswordWithOtp($request, $otp);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:6', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed', 'different:current_password'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'password.min' => 'Mật khẩu mới cần ít nhất 6 ký tự.',
            'password.regex' => 'Mật khẩu mới không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu mới chưa khớp.',
            'password.different' => 'Mật khẩu mới cần khác mật khẩu hiện tại.',
        ], [
            'current_password' => 'mật khẩu hiện tại', 'password' => 'mật khẩu mới', 'password_confirmation' => 'lại mật khẩu mới',
        ]);

        if (!Hash::check($data['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại chưa đúng.']);
        }
        DB::table('users')->where('id', $user->id)->update(['password_hash' => Hash::make($data['password']), 'must_change_password' => false]);
        $request->session()->regenerate();
        if ($forced) {
            return redirect($user->homePath())->with('status', 'Đã đổi mật khẩu.');
        }

        return redirect()->to(route('account.show').'#doi-mat-khau')->with('status', 'Đã đổi mật khẩu.');
    }

    private function updatePasswordWithOtp(Request $request, OtpService $otp)
    {
        $user = $request->user();
        $email = strtolower(trim((string) $user->email));
        $flow = $request->session()->get('otp_flow');
        $ticket = is_array($flow) && ($flow['purpose'] ?? null) === 'password' && ($flow['step'] ?? null) === 'password' && ($flow['email'] ?? null) === $email
            ? (int) ($flow['ticket'] ?? 0)
            : 0;
        if ($ticket === 0) {
            return $this->invalidPasswordFlow($request);
        }

        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'min:6', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'password.min' => 'Mật khẩu mới cần ít nhất 6 ký tự.',
            'password.regex' => 'Mật khẩu mới không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu mới chưa khớp.',
        ], [
            'password' => 'mật khẩu mới', 'password_confirmation' => 'lại mật khẩu mới',
        ]);
        if (Hash::check($data['password'], $user->password_hash)) {
            throw ValidationException::withMessages(['password' => 'Mật khẩu mới cần khác mật khẩu hiện tại.']);
        }

        $updated = DB::transaction(function () use ($otp, $ticket, $email, $user, $data): bool {
            if (!$otp->consume($ticket, $email, 'password_change')) {
                return false;
            }
            DB::table('users')->where('id', $user->id)->update(['password_hash' => Hash::make($data['password']), 'must_change_password' => false]);

            return true;
        });
        if (!$updated) {
            return $this->invalidPasswordFlow($request);
        }

        $request->session()->forget('otp_flow');
        $request->session()->regenerate();

        return redirect()->to(route('account.show').'#doi-mat-khau')->with('status', 'Đã đổi mật khẩu.');
    }

    private function invalidPasswordFlow(Request $request)
    {
        $request->session()->forget('otp_flow');

        return redirect()->to(route('account.show').'#doi-mat-khau')
            ->withErrors(['otp_code' => 'Phiên xác nhận không hợp lệ hoặc đã hết hạn.']);
    }

    public function storeInvitation(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $type = $request->input('account_type') === 'lecturer' ? 'lecturer' : 'student';
        $validator = Validator::make($request->all(), [
            'account_type' => 'required|in:student,lecturer',
            'school_code' => 'required|string|max:32',
            'email' => 'required|string|max:254',
        ], [], ['account_type' => 'nhóm', 'school_code' => 'mã trường', 'email' => 'Gmail']);
        if ($validator->fails()) {
            return $this->invitationBack($type, 'single', $validator->errors()->all());
        }
        $group = array_search($type, InvitationIssuer::TYPES, true);

        return $this->issueInvitations($request, [1 => [$group, (string) $request->input('school_code'), (string) $request->input('email')]], 'single', $type);
    }

    public function importInvitations(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $tab = $request->input('return_tab') === 'lecturer' ? 'lecturer' : 'student';
        $validator = Validator::make($request->all(), [
            'file' => 'required|file|max:512|mimes:csv,txt|extensions:csv',
            'return_tab' => 'nullable|in:student,lecturer',
        ], ['file.required' => 'Chọn tệp CSV.'], ['file' => 'tệp CSV']);
        if ($validator->fails()) {
            return $this->invitationBack($tab, 'import', [])->withErrors($validator);
        }
        $text = (string) file_get_contents($request->file('file')->getRealPath());
        $lines = [];
        foreach (preg_split('/\R/', $text) as $index => $line) {
            if (trim($line) !== '') {
                $separator = str_contains($line, "\t") ? "\t" : (str_contains($line, ';') ? ';' : ',');
                $lines[$index + 1] = str_getcsv($line, $separator, '"', '');
            }
        }
        if (count($lines) > 501) {
            return $this->invitationBack($tab, 'import', ['Mỗi lượt tối đa 500 dòng.']);
        }

        return $this->issueInvitations($request, $lines, 'import', $tab);
    }

    public function invitationTemplate(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        return response()->streamDownload(function (): void {
            echo "\xEF\xBB\xBFnhom,ma,email\n";
        }, 'mau-them-tai-khoan.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function issueInvitations(Request $request, array $lines, string $mode, string $tab)
    {
        [$rows, $problems] = InvitationIssuer::parse($lines);
        [$newRows, $dbProblems] = InvitationIssuer::pending($rows);
        $problems = array_merge($problems, $dbProblems);
        if ($mode === 'single') {
            $problems = array_map(fn ($problem) => preg_replace('/^Dòng \d+: /u', '', $problem), $problems);
        }
        if ($problems !== []) {
            return $this->invitationBack($tab, $mode, $problems);
        }
        if ($rows === []) {
            return $this->invitationBack($tab, $mode, ['Tệp chưa có tài khoản nào.']);
        }
        if ($newRows === []) {
            return redirect()->route('accounts.index', ['tab' => $tab])->with('status', 'Tất cả tài khoản trong danh sách đã được thêm trước đó.');
        }
        try {
            InvitationIssuer::insert($newRows, (int) $request->user()->id, $mode === 'single' ? 'web' : 'web_import');
        } catch (UniqueConstraintViolationException $exception) {
            report($exception);
            return $this->invitationBack($tab, $mode, ['Danh sách vừa thay đổi ở nơi khác. Tải lại trang rồi thử lại.']);
        }

        return redirect()->route('accounts.index', ['tab' => $tab])->with('status', 'Đã thêm '.count($newRows).' tài khoản mới.');
    }

    private function invitationBack(string $tab, string $mode, array $problems)
    {
        $back = redirect()->route('accounts.index', ['tab' => $tab])->with('_invitation_modal', $mode)->withInput(request()->except('file'));

        return $problems === [] ? $back : $back->withErrors(['invitation' => $problems]);
    }
}
