@extends('layouts.borrower')
@section('title', 'Tài khoản của tôi')
@section('content')
@php $passwordErrors = $errors->hasAny(['current_password', 'password', 'password_confirmation']); @endphp
<section class="bp-profile" aria-labelledby="profile-heading">
    <div class="bp-profile-band">
        <span class="bp-avatar bp-profile-avatar" aria-hidden="true">{{ $user->initials() }}</span>
        <div>
            <h1 id="profile-heading">{{ $user->full_name }}</h1>
            <p>{{ $user->email ?? 'Chưa có Gmail' }}</p>
        </div>
    </div>
    <div class="bp-profile-body">
        <h2>Tài khoản của tôi</h2>
        <dl class="bp-profile-list">
            <div><dt>Họ tên</dt><dd>{{ $user->full_name }}</dd></div>
            <div><dt>Tên đăng nhập</dt><dd>{{ $user->login }}</dd></div>
            <div><dt>Gmail</dt><dd>{{ $user->email ?? '—' }}</dd></div>
            <div><dt>Nhóm</dt><dd>{{ $group }}</dd></div>
            <div><dt>Mã trường</dt><dd>{{ $invitation->school_code ?? '—' }}</dd></div>
        </dl>
        <p class="bp-profile-note">Các thông tin trên do trường quản lý. Cần sửa, hãy liên hệ nhân viên phụ trách.</p>
    </div>
    <div class="bp-profile-body" id="doi-mat-khau">
        <h2>Đổi mật khẩu</h2>
        <form method="post" action="{{ route('account.password') }}" class="fields bp-password-form">
            @csrf
            <div class="login-field">
                <label for="current-password">Mật khẩu hiện tại</label>
                <input id="current-password" type="password" name="current_password" autocomplete="current-password" required @if($passwordErrors) autofocus @endif @if($errors->has('current_password')) aria-invalid="true" aria-describedby="current-password-error"@endif>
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
            <button class="primary" type="submit">Đổi mật khẩu</button>
        </form>
    </div>
</section>
@endsection
