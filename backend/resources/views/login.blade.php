@extends('layout')
@section('title', 'Đăng nhập')
@section('content')
@php
    $otpEnabled = (bool) config('otp.required', true);
    $forgotOpen = $otpEnabled && session('otp_flow.purpose') === 'forgot';
    $isGeneralLoginError = session('login_error_scope') === 'general';
    $generalErrors = [];
    if ($isGeneralLoginError && $errors->has('login')) {
        $generalErrors = array_merge($generalErrors, $errors->get('login'));
    }
    foreach ($errors->getMessages() as $field => $messages) {
        if ($field !== 'login' && $field !== 'password') {
            $generalErrors = array_merge($generalErrors, $messages);
        }
    }
    $loginFieldError = $isGeneralLoginError ? null : $errors->first('login');
    $passwordFieldError = $errors->first('password');
    if ($forgotOpen) {
        $generalErrors = [];
        $loginFieldError = null;
        $passwordFieldError = null;
    }
@endphp
<div class="login-backdrop login-backdrop-solo" aria-hidden="true">
    <div class="login-backdrop-photo"></div>
    <div class="login-backdrop-tint"></div>
</div>
<div class="login-solo">
    <section class="login-solo-card" aria-labelledby="login-heading">
        <div class="login-solo-brand">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></div>
        <h1 id="login-heading">Đăng nhập</h1>
        @if(session('status'))
            <p role="status" class="message login-alert">{{ session('status') }}</p>
        @endif
        @if(count($generalErrors) > 0)
            <div role="alert" class="errors login-alert">
                @if(count($generalErrors) === 1)
                    <p>{{ $generalErrors[0] }}</p>
                @else
                    <ul>@foreach($generalErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
            </div>
        @endif
        <form class="fields login-form" method="post" action="/login">
            @csrf
            <div class="login-field">
                <label for="login-input">Tên đăng nhập hoặc email</label>
                <input id="login-input" name="login" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus @if($loginFieldError) aria-invalid="true" aria-describedby="login-error"@endif>
                @if($loginFieldError)<p id="login-error" class="field-error" role="alert">{{ $loginFieldError }}</p>@endif
            </div>
            <div class="login-field">
                <div class="login-label-row">
                    <label for="login-password">Mật khẩu</label>
                    @if($otpEnabled)<button type="submit" form="otp-forgot-open-form" class="login-forgot" formnovalidate>Quên mật khẩu?</button>@endif
                </div>
                <div class="password-field">
                    <input id="login-password" type="password" name="password" autocomplete="current-password" required @if($passwordFieldError) aria-invalid="true" aria-describedby="password-error"@endif>
                    <button type="button" class="password-toggle" data-password-toggle aria-controls="login-password" aria-pressed="false" aria-label="Hiện mật khẩu">
                        <svg class="eye-icon eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-icon eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M10.7 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.3 18.3 0 0 0 2 12s3.5 7 10 7c1.9 0 3.6-.5 5-1.3"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="M3 3l18 18"/></svg>
                    </button>
                </div>
                @if($passwordFieldError)<p id="password-error" class="field-error" role="alert">{{ $passwordFieldError }}</p>@endif
            </div>
            <button class="primary login-submit" type="submit">Đăng nhập</button>
        </form>
        @if($otpEnabled)
            <form id="otp-forgot-open-form" method="post" action="{{ route('otp.forgot.open') }}">@csrf</form>
        @endif
        <p class="auth-switch">Chưa có tài khoản? <a href="{{ route('register') }}">Tạo tài khoản</a></p>
    </section>
</div>
@if($otpEnabled)
    @include('partials.otp-dialog', ['purpose' => 'forgot'])
    <script src="/otp-dialog.js?v={{ filemtime(public_path('otp-dialog.js')) }}" defer></script>
@endif
<script src="/login.js?v={{ filemtime(public_path('login.js')) }}" defer></script>
@endsection
