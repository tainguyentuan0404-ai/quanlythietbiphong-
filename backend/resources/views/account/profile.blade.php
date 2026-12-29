@extends(auth()->user()->canManageEquipment() ? 'layout' : 'layouts.borrower')
@section('styles')
    <link rel="stylesheet" href="/borrower.css?v={{ filemtime(public_path('borrower.css')) }}">
@endsection
@section('title', 'Tài khoản của tôi')
@section('content')
@php
    $codeLabels = ['student' => 'MSSV', 'lecturer' => 'Mã giảng viên'];
    $otpPassword = config('otp.required', true) && filled(auth()->user()->email);
    $passwordFields = [
        ['id' => 'current-password', 'name' => 'current_password', 'label' => 'Mật khẩu hiện tại', 'autocomplete' => 'current-password'],
        ['id' => 'new-password', 'name' => 'password', 'label' => 'Mật khẩu mới', 'autocomplete' => 'new-password', 'help' => 'Ít nhất 6 ký tự.'],
        ['id' => 'new-password-confirmation', 'name' => 'password_confirmation', 'label' => 'Nhập lại mật khẩu mới', 'autocomplete' => 'new-password'],
    ];
@endphp
<div class="bp-profile-shell">
    <div class="bp-profile-page-head">
        <h1>Tài khoản của tôi</h1>
        @if($borrowStats !== null)
            <div class="heading-actions">
                <a class="button" href="{{ route($borrowingRoutePrefix.'index') }}">Xem phiếu của tôi</a>
                <a class="button primary" href="{{ route($borrowingRoutePrefix.'create') }}">Tạo phiếu mượn</a>
            </div>
        @endif
    </div>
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
            @unless($user->canManageEquipment())
            <p class="bp-profile-note">Các thông tin trên do trường quản lý. Cần sửa, hãy liên hệ nhân viên phụ trách.</p>
            @endunless
        </div>
    </section>

    <div class="bp-profile-grid">
        @if($borrowStats !== null)
            <section class="bp-profile-card bp-profile-activity" aria-labelledby="activity-heading">
                <div class="bp-profile-card-head">
                    <h2 id="activity-heading">Hoạt động mượn trả của tôi</h2>
                    <a href="{{ route($borrowingRoutePrefix.'index') }}"><span>Xem tất cả</span>@include('partials.icon', ['name' => 'arrow-right', 'size' => 14])</a>
                </div>
                <div class="summary-strip is-odd-count" style="--kpi-cols: 3">
                    <div @class(['summary-item', 'is-warn' => $borrowStats['overdue'] > 0, 'is-zero' => $borrowStats['active'] === 0])><strong>{{ $borrowStats['active'] }}</strong><span>Đang mượn</span></div>
                    <div @class(['summary-item', 'is-zero' => $borrowStats['pending'] === 0])><strong>{{ $borrowStats['pending'] }}</strong><span>Chờ duyệt / chờ nhận</span></div>
                    <div @class(['summary-item', 'is-zero' => $borrowStats['total'] === 0])><strong>{{ $borrowStats['total'] }}</strong><span>Tổng phiếu đã tạo</span></div>
                </div>
                @if($recentRequests->isEmpty())
                    <p class="bp-profile-empty">Bạn chưa có phiếu mượn nào.</p>
                @else
                    <ul class="bp-profile-requests">
                        @foreach($recentRequests as $row)
                            <li>
                                <a class="bp-profile-request" href="{{ route($borrowingRoutePrefix.'show', $row->id) }}">
                                    <span class="bp-profile-request-main">
                                        <span class="bp-profile-request-id">Phiếu #{{ $row->id }}</span>
                                        @if($row->items_summary)<span class="bp-profile-request-items">{{ $row->items_summary }}</span>@endif
                                        <small>Hạn trả {{ $row->due_display }}</small>
                                    </span>
                                    <span class="bp-status-badge is-{{ $row->badge_tone }}">{{ $row->status_label }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a class="bp-profile-card-foot" href="{{ route($maintenanceRoutePrefix.'reports.create') }}">Báo hỏng thiết bị</a>
            </section>
        @endif

        <section class="bp-profile-card bp-password-card" id="doi-mat-khau" data-password-panel aria-labelledby="password-heading">
            <h2 id="password-heading">Đổi mật khẩu</h2>
            @if($otpPassword)
            @if(session('otp_error'))<p class="field-error" role="alert">{{ session('otp_error') }}</p>@endif
            @if(!is_array(session('otp_flow')))@error('otp_code')<p class="field-error" role="alert">{{ $message }}</p>@enderror @endif
            <form method="post" action="{{ route('otp.password.send') }}" data-single-submit>
                @csrf
                <button class="primary" type="submit">Đổi mật khẩu</button>
            </form>
            @else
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
                            <input id="{{ $field['id'] }}" type="password" name="{{ $field['name'] }}" autocomplete="{{ $field['autocomplete'] }}" @if($field['name'] === 'password') minlength="6" @endif required @if($hasError) aria-invalid="true"@endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}"@endif>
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
            @endif
        </section>
    </div>
</div>
<script src="/login.js?v={{ filemtime(public_path('login.js')) }}" defer></script>
<script src="/account-profile.js?v={{ filemtime(public_path('account-profile.js')) }}" defer></script>
@if($otpPassword)
    @include('partials.otp-dialog', ['purpose' => 'password'])
    <script src="/otp-dialog.js?v={{ filemtime(public_path('otp-dialog.js')) }}" defer></script>
@endif
@endsection
