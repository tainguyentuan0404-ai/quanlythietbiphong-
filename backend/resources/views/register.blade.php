@extends('layout')
@section('title', 'Tạo tài khoản')
@section('content')
<div class="login-backdrop" aria-hidden="true">
    <div class="login-backdrop-photo"></div>
    <div class="login-backdrop-tint"></div>
</div>
<div class="login-shell">
    <div class="login-hero">
        <div class="login-hero-content">
            <div class="login-brand">@include('partials.brand-icon')<span class="login-brand-name">Quản Lý Thiết Bị</span></div>
            <p class="login-hero-desc">Hệ thống quản lý mượn trả, tồn kho và kiểm kê thiết bị phòng thực hành.</p>
        </div>
    </div>
    <div class="login-card-wrap">
        <section class="panel login-card" aria-labelledby="register-heading">
            <h1 id="register-heading">Tạo tài khoản</h1>
            <p class="hint login-audience">Dành cho sinh viên và giảng viên mượn thiết bị.</p>
            <form method="post" action="{{ route('register') }}" class="fields login-form register-form" data-single-submit>
                @csrf
                <div class="login-field">
                    <label for="register-full-name">Họ tên</label>
                    <input id="register-full-name" name="full_name" autocomplete="name" maxlength="255" value="{{ old('full_name') }}" required autofocus @if($errors->has('full_name')) aria-invalid="true" aria-describedby="register-full-name-error"@endif>
                    @error('full_name')<p id="register-full-name-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="register-login">Tên đăng nhập</label>
                    <input id="register-login" name="login" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="64" value="{{ old('login') }}" required @if($errors->has('login')) aria-invalid="true" aria-describedby="register-login-error"@endif>
                    @error('login')<p id="register-login-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="register-email">Email đã đăng ký với trường</label>
                    <input id="register-email" type="email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="254" value="{{ old('email') }}" aria-describedby="{{ $errors->has('email') ? 'email-help register-email-error' : 'email-help' }}" required @if($errors->has('email')) aria-invalid="true"@endif>
                    <small id="email-help">Dùng đúng email nhà trường đã cấp suất đăng ký cho bạn.</small>
                    @error('email')<p id="register-email-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="register-activation-code">Mã kích hoạt do trường cấp</label>
                    <input id="register-activation-code" name="activation_code" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" maxlength="64" aria-describedby="{{ $errors->has('activation_code') ? 'activation-code-help register-activation-code-error' : 'activation-code-help' }}" required @if($errors->has('activation_code')) aria-invalid="true"@endif>
                    <small id="activation-code-help">Mã gồm 12 ký tự, ví dụ ABCD-EFGH-JK23.</small>
                    @error('activation_code')<p id="register-activation-code-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="register-password">Mật khẩu</label>
                    <div class="password-field">
                        <input id="register-password" type="password" name="password" autocomplete="new-password" minlength="12" aria-describedby="{{ $errors->has('password') ? 'password-help register-password-error' : 'password-help' }}" required @if($errors->has('password')) aria-invalid="true"@endif>
                        <button type="button" class="password-toggle" data-password-toggle aria-controls="register-password" aria-pressed="false" aria-label="Hiện mật khẩu">
                            <svg class="eye-icon eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-icon eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M10.7 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.3 18.3 0 0 0 2 12s3.5 7 10 7c1.9 0 3.6-.5 5-1.3"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="M3 3l18 18"/></svg>
                        </button>
                    </div>
                    <small id="password-help">Ít nhất 12 ký tự.</small>
                    @error('password')<p id="register-password-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="register-password-confirmation">Nhập lại mật khẩu</label>
                    <div class="password-field">
                        <input id="register-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" required @if($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="register-password-confirmation-error"@endif>
                        <button type="button" class="password-toggle" data-password-toggle aria-controls="register-password-confirmation" aria-pressed="false" aria-label="Hiện mật khẩu">
                            <svg class="eye-icon eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-icon eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M10.7 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.3 18.3 0 0 0 2 12s3.5 7 10 7c1.9 0 3.6-.5 5-1.3"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="M3 3l18 18"/></svg>
                        </button>
                    </div>
                    @error('password_confirmation')<p id="register-password-confirmation-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="primary login-submit" type="submit">Tạo tài khoản</button>
            </form>
            <p class="auth-switch">Đã có tài khoản? <a href="{{ route('login') }}">Đăng nhập</a></p>
        </section>
    </div>
</div>
<script src="/login.js?v={{ filemtime(public_path('login.js')) }}" defer></script>
@endsection
