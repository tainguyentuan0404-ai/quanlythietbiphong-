<?php

namespace App\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegistrationController
{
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
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc,filter', 'regex:/\A(?:dhsv|dhgv)[a-z0-9]+@/i', 'unique:users,email', 'unique:users,login'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute không hợp lệ.',
            'max' => ':attribute tối đa :max ký tự.',
            'login.regex' => 'Tên đăng nhập chỉ dùng chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'login.unique' => 'Tên đăng nhập đã được sử dụng.',
            'email.email' => 'Vui lòng nhập đúng địa chỉ email.',
            'email.regex' => 'Dùng DHSV kèm MSSV hoặc DHGV kèm mã giảng viên trước dấu @.',
            'email.unique' => 'Email này đã được sử dụng.',
            'password.min' => 'Mật khẩu cần ít nhất 12 ký tự.',
            'password.regex' => 'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu chưa khớp.',
        ], [
            'full_name' => 'họ tên', 'login' => 'tên đăng nhập', 'email' => 'email trường',
            'password' => 'mật khẩu', 'password_confirmation' => 'lại mật khẩu',
        ]);

        $hash = Hash::make($data['password']);
        try {
            DB::transaction(function () use ($data, $hash) {
                DB::table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
                DB::table('users')->insert([
                    'full_name' => $data['full_name'],
                    'login' => $data['login'],
                    'email' => $data['email'],
                    'password_hash' => $hash,
                    'role_id' => DB::table('roles')->where('code', 'borrower')->value('id'),
                    'is_active' => true,
                ]);
            });
        } catch (UniqueConstraintViolationException $error) {
            $messages = [];
            if (DB::table('users')->where('login', $data['login'])->exists()) {
                $messages['login'] = 'Tên đăng nhập đã được sử dụng.';
            }
            if (
                DB::table('users')->where('email', $data['email'])->exists()
                || DB::table('users')->where('login', $data['email'])->exists()
            ) {
                $messages['email'] = 'Email này đã được sử dụng.';
            }
            if ($messages === []) {
                $messages['login'] = 'Tên đăng nhập hoặc email đã được sử dụng.';
            }
            throw ValidationException::withMessages($messages);
        }

        return redirect()->route('login')->with('status', 'Đã tạo tài khoản. Bạn có thể đăng nhập bằng tên hoặc email.')->withInput(['login' => $data['login']]);
    }
}
