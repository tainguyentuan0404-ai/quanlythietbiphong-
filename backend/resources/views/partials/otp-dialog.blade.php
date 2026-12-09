@php
    $flow = session('otp_flow');
    $step = is_array($flow) && ($flow['purpose'] ?? null) === $purpose ? ($flow['step'] ?? null) : null;
    $hasValidPending = $purpose !== 'register' || session()->has('registration.pending');
    $shouldOpen = in_array($step, ['email', 'code', 'password'], true) && $hasValidPending;
    $dbPurpose = match ($purpose) {
        'register' => 'register',
        'forgot' => 'password_reset',
        'password' => 'password_change',
        default => null,
    };
    $flowEmail = is_array($flow) ? (string) ($flow['email'] ?? '') : '';
    $maskedEmail = '';
    if ($flowEmail !== '' && str_contains($flowEmail, '@')) {
        [$localPart, $domainPart] = explode('@', $flowEmail, 2);
        $maskedEmail = mb_substr($localPart, 0, 1).'****@'.$domainPart;
    }
    $nextResend = ($shouldOpen && $step === 'code' && $dbPurpose !== null && $flowEmail !== '')
        ? app(\App\Support\Otp\OtpService::class)->nextResendAt($flowEmail, $dbPurpose)
        : null;
    $remainingSeconds = $nextResend !== null && $nextResend->isFuture()
        ? (int) max(0, ceil(now('UTC')->diffInSeconds($nextResend, false)))
        : 0;
    $dialogTitle = match ($step) {
        'email' => 'Quên mật khẩu',
        'code' => 'Nhập mã xác nhận',
        'password' => 'Đặt mật khẩu mới',
        default => '',
    };
@endphp
@if($shouldOpen)
<dialog id="otp-dialog" class="equipment-modal otp-dialog" open data-initial-open="1" data-otp-dialog data-cancel-form="otp-cancel-form" aria-labelledby="otp-dialog-title">
    <div class="equipment-modal-card">
        <div class="equipment-modal-head">
            <h2 id="otp-dialog-title">{{ $dialogTitle }}</h2>
        </div>
        <form id="otp-cancel-form" method="post" action="{{ route('otp.cancel', $purpose) }}" data-single-submit>
            @csrf
        </form>
        @if($step === 'email')
            <form method="post" action="{{ route('otp.forgot.send') }}" class="fields" data-single-submit>
                @csrf
                <div class="login-field">
                    <label for="otp-forgot-email">Gmail</label>
                    <input id="otp-forgot-email" type="email" name="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="254" value="{{ old('email') }}" required data-otp-autofocus @if($errors->has('email')) aria-invalid="true" aria-describedby="otp-forgot-email-error"@endif>
                    @error('email')<p id="otp-forgot-email-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="equipment-modal-actions otp-actions">
                    <button type="submit" form="otp-cancel-form" class="ghost otp-cancel-btn">Hủy</button>
                    <button type="submit" class="primary">Gửi mã</button>
                </div>
            </form>
        @elseif($step === 'code')
            @if($maskedEmail !== '')
                <p class="otp-target">Đã gửi tới <strong>{{ $maskedEmail }}</strong></p>
            @endif
            @if(session('otp_status'))
                <p class="otp-status" role="status">{{ session('otp_status') }}</p>
            @endif
            @if(session('otp_error'))
                <p class="field-error" role="alert">{{ session('otp_error') }}</p>
            @endif
            <form id="otp-resend-form" method="post" action="{{ route('otp.resend', $purpose) }}" data-single-submit>
                @csrf
            </form>
            <form id="otp-verify-form" method="post" action="{{ route('otp.verify', $purpose) }}" class="fields" data-single-submit>
                @csrf
                <div class="login-field">
                    <input id="otp-code-input" class="otp-input" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-label="Mã xác nhận" required data-otp-input data-otp-autofocus @if($errors->has('otp_code')) aria-invalid="true" aria-describedby="otp-code-error"@endif>
                    @error('otp_code')<p id="otp-code-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="otp-action-row">
                    <button type="submit" form="otp-resend-form" class="otp-resend-btn" data-otp-resend data-resend-at="{{ $nextResend?->toIso8601String() ?? '' }}" @if($remainingSeconds > 0) disabled @endif>{{ $remainingSeconds > 0 ? 'Gửi lại '.$remainingSeconds.'s' : 'Gửi lại' }}</button>
                    <div class="otp-actions">
                        <button type="submit" form="otp-cancel-form" class="ghost otp-cancel-btn">Hủy</button>
                        <button type="submit" class="primary">Xác nhận</button>
                    </div>
                </div>
            </form>
        @elseif($step === 'password')
            @php
                $passwordAction = $purpose === 'forgot' ? url('/quen-mat-khau/dat-lai') : route('account.password');
            @endphp
            <form method="post" action="{{ $passwordAction }}" class="fields" data-single-submit>
                @csrf
                @error('otp_code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <div class="login-field">
                    <label for="otp-new-password">Mật khẩu mới</label>
                    <input id="otp-new-password" type="password" name="password" autocomplete="new-password" minlength="12" required data-otp-autofocus @if($errors->has('password')) aria-invalid="true" aria-describedby="otp-new-password-error"@endif>
                    <small>Ít nhất 12 ký tự.</small>
                    @error('password')<p id="otp-new-password-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="login-field">
                    <label for="otp-new-password-confirmation">Nhập lại mật khẩu</label>
                    <input id="otp-new-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required @if($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="otp-new-password-confirmation-error"@endif>
                    @error('password_confirmation')<p id="otp-new-password-confirmation-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="equipment-modal-actions otp-actions">
                    <button type="submit" form="otp-cancel-form" class="ghost otp-cancel-btn">Hủy</button>
                    <button type="submit" class="primary">Lưu mật khẩu</button>
                </div>
            </form>
        @endif
    </div>
</dialog>
@endif
