<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionController
{
    public function home(Request $request)
    {
        if (!Auth::check()) {
            return redirect('/login');
        }
        $user = $request->user();
        if (!$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect('/login')
                ->withErrors(['login' => 'Tài khoản đã bị khóa.'])
                ->with('login_error_scope', 'general');
        }
        return redirect($user->homePath());
    }

    public function create(Request $request)
    {
        if (Auth::check() && $request->user()->is_active) {
            return redirect($request->user()->homePath());
        }
        return view('login');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate(
            ['login' => 'required|string|max:254', 'password' => 'required|string|max:255'],
            [
                'login.required' => 'Vui lòng nhập tên đăng nhập.',
                'login.max' => 'Tên đăng nhập hoặc email tối đa 254 ký tự.',
                'password.required' => 'Vui lòng nhập mật khẩu.',
                'password.max' => 'Mật khẩu tối đa 255 ký tự.',
            ]
        );
        $identifier = trim($credentials['login']);
        $field = 'login';
        if (str_contains($identifier, '@') && !User::where('login', $identifier)->exists()) {
            $field = 'email';
            $identifier = strtolower($identifier);
        }
        if (!Auth::attempt([$field => $identifier, 'password' => $credentials['password'], 'is_active' => true])) {
            return back()
                ->withErrors(['login' => 'Tên đăng nhập hoặc mật khẩu chưa đúng, hoặc tài khoản đã bị khóa.'])
                ->with('login_error_scope', 'general')
                ->onlyInput('login');
        }
        $request->session()->regenerate();
        $user = $request->user();
        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && $intended !== '' && $user->canAccessIntendedUrl($intended, $request->getHost())) {
            return redirect()->to($intended);
        }
        return redirect($user->homePath());
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login');
    }
}
