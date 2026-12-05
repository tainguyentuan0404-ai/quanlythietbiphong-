<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RegistrationController
{
    private const INVALID_INVITATION = 'Email hoặc mã kích hoạt không đúng, hoặc suất đăng ký đã được sử dụng.';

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
            'activation_code' => ['required', 'string', 'max:64'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute không hợp lệ.',
            'max' => ':attribute tối đa :max ký tự.',
            'login.regex' => 'Tên đăng nhập chỉ dùng chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'login.unique' => 'Tên đăng nhập đã được sử dụng.',
            'email.email' => 'Vui lòng nhập đúng địa chỉ email.',
            'password.min' => 'Mật khẩu cần ít nhất 12 ký tự.',
            'password.regex' => 'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu chưa khớp.',
        ], [
            'full_name' => 'họ tên', 'login' => 'tên đăng nhập', 'email' => 'email đã đăng ký với trường',
            'activation_code' => 'mã kích hoạt', 'password' => 'mật khẩu', 'password_confirmation' => 'lại mật khẩu',
        ]);

        $limiterKey = 'registration-invitation:'.sha1($data['email']);
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            throw ValidationException::withMessages([
                'activation_code' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau '.ceil(RateLimiter::availableIn($limiterKey) / 60).' phút.',
            ]);
        }

        $code = strtoupper(preg_replace('/[\s-]+/', '', $data['activation_code']));
        $hash = Hash::make($data['password']);
        try {
            $created = DB::transaction(function () use ($data, $code, $hash) {
                $invitation = DB::table('registration_invitations')
                    ->where('email', $data['email'])
                    ->lockForUpdate()
                    ->first();
                if (
                    !$invitation
                    || $invitation->user_id !== null
                    || !Hash::check($code, $invitation->activation_hash)
                    || DB::table('users')->where('login', $invitation->email)->orWhere('email', $invitation->email)->exists()
                ) {
                    return false;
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

                return true;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (DB::table('users')->where('login', $data['login'])->exists()) {
                throw ValidationException::withMessages(['login' => 'Tên đăng nhập đã được sử dụng.']);
            }
            throw ValidationException::withMessages(['activation_code' => self::INVALID_INVITATION]);
        }

        if (!$created) {
            RateLimiter::hit($limiterKey, 15 * 60);
            throw ValidationException::withMessages(['activation_code' => self::INVALID_INVITATION]);
        }

        RateLimiter::clear($limiterKey);

        return redirect()->route('login')->with('status', 'Đã tạo tài khoản. Bạn có thể đăng nhập bằng tên hoặc email.')->withInput(['login' => $data['login']]);
    }
}
