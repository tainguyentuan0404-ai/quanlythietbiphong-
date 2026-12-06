@extends('layouts.borrower')
@section('title', 'Tài khoản của tôi')
@section('content')
@php
    $passwordErrors = $errors->hasAny(['current_password', 'password', 'password_confirmation']);
    $codeLabels = ['student' => 'MSSV', 'lecturer' => 'Mã giảng viên'];
@endphp
<section class="bp-profile" aria-labelledby="profile-heading">
    <div class="bp-profile-band">
        <span class="bp-avatar bp-profile-avatar" aria-hidden="true">{{ $user->initials() }}</span>
        <div>
            <h1 id="profile-heading">{{ $user->full_name }}</h1>
            <p class="bp-profile-meta"><span>{{ $group }}</span>@if($invitation && isset($codeLabels[$invitation->account_type]))<span>{{ $codeLabels[$invitation->account_type] }} {{ $invitation->school_code }}</span>@endif</p>
        </div>
    </div>
    <div class="bp-profile-body">
        <dl class="bp-profile-list">
            <div><dt>Gmail</dt><dd>{{ $user->email ?? '—' }}</dd></div>
            <div><dt>Tên đăng nhập</dt><dd>{{ $user->login }}</dd></div>
        </dl>
        <p class="bp-profile-note">Các thông tin trên do trường quản lý. Cần sửa, hãy liên hệ nhân viên phụ trách.</p>
        <details class="bp-password" id="doi-mat-khau" data-password-panel @if($passwordErrors) open @endif>
            <summary>@include('partials.icon', ['name' => 'key'])<span>Đổi mật khẩu</span><span class="bp-password-chevron" aria-hidden="true"></span></summary>
            <form method="post" action="{{ route('account.password') }}" class="fields bp-password-form">
                @csrf
                <div class="login-field">
                    <label for="current-password">Mật khẩu hiện tại</label>
                    <input id="current-password" type="password" name="current_password" autocomplete="current-password" required @if($errors->has('current_password')) aria-invalid="true" aria-describedby="current-password-error"@endif>
                    @error('current_password')<p id="current-password-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="new-password">Mật khẩu mới</label>
                    <input id="new-password" type="password" name="password" autocomplete="new-password" minlength="12" aria-describedby="{{ $errors->has('password') ? 'new-password-help new-password-error' : 'new-password-help' }}" required @if($errors->has('password')) aria-invalid="true"@endif>
                    <small id="new-password-help">Ít nhất 12 ký tự.</small>
                    @error('password')<p id="new-password-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="new-password-confirmation">Nhập lại mật khẩu mới</label>
                    <input id="new-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" required @if($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="new-password-confirmation-error"@endif>
                    @error('password_confirmation')<p id="new-password-confirmation-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="primary" type="submit">Lưu mật khẩu</button>
            </form>
        </details>
    </div>
</section>
<script src="/account-profile.js?v={{ filemtime(public_path('account-profile.js')) }}" defer></script>
@endsection
