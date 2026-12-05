<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegistrationController
{
    private const NOT_INVITED = 'Gmail này chưa có trong danh sách trường cấp.';
    private const ALREADY_USED = 'Gmail này đã đăng ký. Nếu tài khoản này không phải của bạn, hãy liên hệ nhân viên phụ trách.';

    public function create()
    {
        return view('register');
    }

    public function store(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'login' => ['bail', 'required', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9._-]+\z/', 'unique:users,login'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc,filter'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute không hợp lệ.',
            'max' => ':attribute tối đa :max ký tự.',
            'login.regex' => 'Tên đăng nhập chỉ dùng chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'login.unique' => 'Tên đăng nhập đã được sử dụng.',
            'email.email' => 'Vui lòng nhập đúng địa chỉ Gmail.',
            'password.min' => 'Mật khẩu cần ít nhất 12 ký tự.',
            'password.regex' => 'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu chưa khớp.',
        ], [
            'full_name' => 'họ tên', 'login' => 'tên đăng nhập', 'email' => 'Gmail',
            'password' => 'mật khẩu', 'password_confirmation' => 'lại mật khẩu',
        ]);

        $hash = Hash::make($data['password']);
        try {
            $error = DB::transaction(function () use ($data, $hash) {
                $invitation = DB::table('registration_invitations')
                    ->where('email', $data['email'])
                    ->lockForUpdate()
                    ->first();
                if (!$invitation) {
                    return self::NOT_INVITED;
                }
                if (
                    $invitation->user_id !== null
                    || DB::table('users')->where('login', $invitation->email)->orWhere('email', $invitation->email)->exists()
                ) {
                    return self::ALREADY_USED;
                }

                DB::table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
                $userId = DB::table('users')->insertGetId([
                    'full_name' => $data['full_name'],
                    'login' => $data['login'],
                    'email' => $invitation->email,
                    'password_hash' => $hash,
                    'role_id' => DB::table('roles')->where('code', 'borrower')->value('id'),
                    'is_active' => true,
                ]);
                DB::table('registration_invitations')
                    ->where('id', $invitation->id)
                    ->update(['user_id' => $userId, 'used_at' => now()]);

                return null;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (DB::table('users')->where('login', $data['login'])->exists()) {
                throw ValidationException::withMessages(['login' => 'Tên đăng nhập đã được sử dụng.']);
            }
            throw ValidationException::withMessages(['email' => self::ALREADY_USED]);
        }

        if ($error !== null) {
            throw ValidationException::withMessages(['email' => $error]);
        }

        return redirect()->route('login')->with('status', 'Đã tạo tài khoản. Bạn có thể đăng nhập bằng tên hoặc email.')->withInput(['login' => $data['login']]);
    }
}
