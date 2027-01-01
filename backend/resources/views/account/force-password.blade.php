@extends('layout')
@section('title', 'Đổi mật khẩu')
@section('content')
@php
    $fields = [
        ['id' => 'current-password', 'name' => 'current_password', 'label' => 'Mật khẩu tạm trong thư', 'autocomplete' => 'current-password'],
        ['id' => 'new-password', 'name' => 'password', 'label' => 'Mật khẩu mới', 'autocomplete' => 'new-password'],
        ['id' => 'new-password-confirmation', 'name' => 'password_confirmation', 'label' => 'Nhập lại mật khẩu mới', 'autocomplete' => 'new-password'],
    ];
@endphp
<div class="login-backdrop login-backdrop-solo" aria-hidden="true">
    <div class="login-backdrop-photo"></div>
    <div class="login-backdrop-tint"></div>
</div>
<div class="login-solo">
    <section class="login-solo-card" aria-labelledby="force-password-heading">
        <div class="login-solo-brand">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></div>
        <h1 id="force-password-heading">Đổi mật khẩu</h1>
        <form class="fields login-form" method="post" action="{{ route('account.password') }}" data-single-submit>
            @csrf
            <input type="text" name="username" value="{{ auth()->user()->login }}" autocomplete="username" hidden>
            @foreach($fields as $field)
                <div class="login-field">
                    <label for="{{ $field['id'] }}">{{ $field['label'] }}</label>
                    <div class="password-field">
                        <input id="{{ $field['id'] }}" type="password" name="{{ $field['name'] }}" autocomplete="{{ $field['autocomplete'] }}" @if($field['name'] === 'password') minlength="6" @endif required @if($loop->first) autofocus @endif @if($errors->has($field['name'])) aria-invalid="true" aria-describedby="{{ $field['id'] }}-error" @endif>
                        @include('partials.password-toggle', ['inputId' => $field['id']])
                    </div>
                    @error($field['name'])<p id="{{ $field['id'] }}-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <button class="primary login-submit" type="submit">Lưu mật khẩu</button>
        </form>
        <form method="post" action="/logout" class="auth-switch">@csrf<button type="submit" class="login-forgot">Đăng xuất</button></form>
    </section>
</div>
<script src="/login.js?v={{ filemtime(public_path('login.js')) }}" defer></script>
@endsection
