<?php

namespace App\Http\Controllers;

use App\Support\RegistrationRevocation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountController
{
    private const TYPES = ['student' => 'Sinh viên', 'lecturer' => 'Giảng viên'];

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filter = $request->validate(['q' => 'nullable|string|max:254', 'tab' => 'nullable|in:student,lecturer']);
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

        return view('accounts.index', ['rows' => $rows->get(), 'tab' => $tab]);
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
        ]);
        $back = isset($data['return_tab'])
            ? redirect()->route('accounts.index', array_filter(['tab' => $data['return_tab'], 'q' => $data['return_q'] ?? null]))
            : redirect()->route('accounts.show', $id);
        $result = RegistrationRevocation::revoke($id, (int) $data['user_id'], (int) $request->user()->id);
        if ($result === null) {
            return $back->withErrors(['user_id' => 'Suất này vừa thay đổi hoặc không phải tài khoản người mượn. Xem lại rồi thử lại.']);
        }

        $message = $result['history']
            ? "Đã khóa tài khoản {$result['full_name']}, giữ phiếu cũ và mở lại suất {$result['email']}."
            : "Đã xóa tài khoản {$result['full_name']} và mở lại suất {$result['email']}.";
        if ($result['open_borrowings'] > 0) {
            $message .= " Tài khoản cũ còn {$result['open_borrowings']} phiếu chưa kết thúc, cần đối soát riêng.";
        }

        return $back->with('status', $message);
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $invitation = DB::table('registration_invitations')->where('user_id', $user->id)->first();
        $group = $invitation
            ? self::TYPES[$invitation->account_type] ?? $invitation->account_type
            : ($user->canManageEquipment() ? 'Nhân viên phụ trách' : 'Người mượn');

        return view('account.profile', ['user' => $user, 'invitation' => $invitation, 'group' => $group]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed', 'different:current_password'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'password.min' => 'Mật khẩu mới cần ít nhất 12 ký tự.',
            'password.regex' => 'Mật khẩu mới không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu mới chưa khớp.',
            'password.different' => 'Mật khẩu mới cần khác mật khẩu hiện tại.',
        ], [
            'current_password' => 'mật khẩu hiện tại', 'password' => 'mật khẩu mới', 'password_confirmation' => 'lại mật khẩu mới',
        ]);

        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password_hash)) {
            throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại chưa đúng.']);
        }
        DB::table('users')->where('id', $user->id)->update(['password_hash' => Hash::make($data['password'])]);
        $request->session()->regenerate();

        return redirect()->to(route('account.show').'#doi-mat-khau')->with('status', 'Đã đổi mật khẩu.');
    }
}
