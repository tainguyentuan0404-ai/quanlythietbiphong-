@extends('layouts.borrower')
@section('title', 'Tài khoản của tôi')
@section('content')
@php
    $codeLabels = ['student' => 'MSSV', 'lecturer' => 'Mã giảng viên'];
    $passwordFields = [
        ['id' => 'current-password', 'name' => 'current_password', 'label' => 'Mật khẩu hiện tại', 'autocomplete' => 'current-password'],
        ['id' => 'new-password', 'name' => 'password', 'label' => 'Mật khẩu mới', 'autocomplete' => 'new-password', 'help' => 'Ít nhất 12 ký tự.'],
        ['id' => 'new-password-confirmation', 'name' => 'password_confirmation', 'label' => 'Nhập lại mật khẩu mới', 'autocomplete' => 'new-password'],
    ];
@endphp
<div class="bp-profile-shell">
    <div class="bp-profile-page-head">
        <h1>Tài khoản của tôi</h1>
        @if($borrowStats !== null)
            <div class="heading-actions">
                <a class="button" href="{{ route($borrowingRoutePrefix.'index') }}">@include('partials.icon', ['name' => 'files'])<span>Xem phiếu của tôi</span></a>
                <a class="button primary" href="{{ route($borrowingRoutePrefix.'create') }}">@include('partials.icon', ['name' => 'plus-lg'])<span>Tạo phiếu mượn</span></a>
            </div>
        @endif
    </div>
    <div class="bp-profile-grid">
        <div class="bp-profile-main">
            <section class="bp-profile" aria-labelledby="profile-heading">
                <div class="bp-profile-band">
                    <span class="bp-avatar bp-profile-avatar" aria-hidden="true">{{ $user->initials() }}</span>
                    <div class="bp-profile-ident">
                        <h2 id="profile-heading">{{ $user->full_name }}</h2>
                        <p class="bp-profile-meta"><span>{{ $group }}</span>@if($invitation && isset($codeLabels[$invitation->account_type]))<span>{{ $codeLabels[$invitation->account_type] }} {{ $invitation->school_code }}</span>@endif</p>
                    </div>
                    <span class="tag tag-ok bp-profile-state">Đang hoạt động</span>
                </div>
                <div class="bp-profile-body">
                    <dl class="bp-profile-list">
                        <div><dt>Gmail</dt><dd>{{ $user->email ?? '—' }}</dd></div>
                        <div><dt>Tên đăng nhập</dt><dd>{{ $user->login }}</dd></div>
                        @if($invitation)
                            <div><dt>Mã trường</dt><dd>{{ $invitation->school_code }}</dd></div>
                        @else
                            <div><dt>Vai trò</dt><dd>{{ $group }}</dd></div>
                        @endif
                        <div><dt>Ngày kích hoạt</dt><dd>{{ $registeredAt ?? '—' }}</dd></div>
                    </dl>
                    <p class="bp-profile-note">Các thông tin trên do trường quản lý. Cần sửa, hãy liên hệ nhân viên phụ trách.</p>
                </div>
            </section>

            @if($borrowStats !== null)
                <section class="bp-profile-card bp-profile-activity" aria-labelledby="activity-heading">
                    <div class="bp-profile-card-head">
                        <h2 id="activity-heading">@include('partials.icon', ['name' => 'clock-history'])<span>Hoạt động mượn trả của tôi</span></h2>
                        <a href="{{ route($borrowingRoutePrefix.'index') }}"><span>Xem tất cả</span>@include('partials.icon', ['name' => 'arrow-right', 'size' => 14])</a>
                    </div>
                    <dl class="bp-profile-stats">
                        <div @class(['is-warn' => $borrowStats['overdue'] > 0])><dt>Đang mượn</dt><dd>{{ $borrowStats['active'] }}</dd></div>
                        <div><dt>Chờ duyệt / chờ nhận</dt><dd>{{ $borrowStats['pending'] }}</dd></div>
                        <div><dt>Tổng phiếu đã tạo</dt><dd>{{ $borrowStats['total'] }}</dd></div>
                    </dl>
                    @if($recentRequests->isEmpty())
                        <p class="bp-profile-empty">Bạn chưa có phiếu mượn nào.</p>
                    @else
                        <ul class="bp-profile-requests">
                            @foreach($recentRequests as $row)
                                <li>
                                    <div class="bp-req-head">
                                        <a class="bp-req-title" href="{{ route($borrowingRoutePrefix.'show', $row->id) }}">Phiếu #{{ sprintf('%03d', $row->id) }}</a>
                                        <span class="bp-status-badge is-{{ $row->badge_tone }}">{{ $row->status_label }}</span>
                                    </div>
                                    @if($row->items_summary)<span class="bp-profile-request-items">{{ $row->items_summary }}</span>@endif
                                    <small>Hạn trả {{ $row->due_display }}</small>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <a class="bp-profile-card-foot" href="{{ route($maintenanceRoutePrefix.'reports.create') }}">@include('partials.icon', ['name' => 'exclamation-triangle'])<span>Báo hỏng thiết bị</span></a>
                </section>
            @endif
        </div>

        <section class="bp-profile-card bp-password-card" id="doi-mat-khau" data-password-panel aria-labelledby="password-heading">
            <h2 id="password-heading">@include('partials.icon', ['name' => 'key'])<span>Đổi mật khẩu</span></h2>
            <form method="post" action="{{ route('account.password') }}" class="fields bp-password-form" data-single-submit>
                @csrf
                @foreach($passwordFields as $field)
                    @php
                        $hasError = $errors->has($field['name']);
                        $describedBy = trim((isset($field['help']) ? $field['id'].'-help ' : '').($hasError ? $field['id'].'-error' : ''));
                    @endphp
                    <div class="login-field">
                        <label for="{{ $field['id'] }}">{{ $field['label'] }}</label>
                        <div class="password-field">
                            <input id="{{ $field['id'] }}" type="password" name="{{ $field['name'] }}" autocomplete="{{ $field['autocomplete'] }}" @if($field['name'] === 'password') minlength="12" @endif required @if($hasError) aria-invalid="true"@endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}"@endif>
                            <button type="button" class="password-toggle" data-password-toggle aria-controls="{{ $field['id'] }}" aria-pressed="false" aria-label="Hiện mật khẩu">
                                <svg class="eye-icon eye-open" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="eye-icon eye-closed" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" hidden><path d="M10.7 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.3 18.3 0 0 0 2 12s3.5 7 10 7c1.9 0 3.6-.5 5-1.3"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="M3 3l18 18"/></svg>
                            </button>
                        </div>
                        @isset($field['help'])<small id="{{ $field['id'] }}-help">{{ $field['help'] }}</small>@endisset
                        @error($field['name'])<p id="{{ $field['id'] }}-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <button class="primary" type="submit">Lưu mật khẩu</button>
            </form>
        </section>
    </div>
</div>
<script src="/login.js?v={{ filemtime(public_path('login.js')) }}" defer></script>
<script src="/account-profile.js?v={{ filemtime(public_path('account-profile.js')) }}" defer></script>
@endsection
