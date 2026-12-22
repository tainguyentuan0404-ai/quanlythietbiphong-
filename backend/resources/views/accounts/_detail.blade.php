@php
    $isLecturer = $invitation->account_type === 'lecturer';
    $status = $user ? ($user->is_active ? ['Đang hoạt động', 'tag-ok'] : ['Đã khóa', 'tag-warn']) : ['Chưa đăng ký', ''];
@endphp
<div class="equipment-modal-head">
    <div class="account-dialog-heading">
        <h2 id="account-dialog-title">{{ $user->full_name ?? $invitation->email }}</h2>
        <span class="tag status-tag {{ $status[1] }}">{{ $status[0] }}</span>
    </div>
    <button type="button" class="equipment-modal-close" data-account-dialog-close aria-label="Đóng hộp thoại">@include('partials.icon', ['name' => 'x-lg', 'size' => 16])</button>
</div>
<div data-account-step="detail">
    <div class="detail-grid account-dialog-grid">
        @if($user)
            <div><span class="detail-label">{{ $isLecturer ? 'Gmail giảng viên' : 'Gmail sinh viên' }}</span><span class="accounts-email">{{ $invitation->email }}</span></div>
        @endif
        <div><span class="detail-label">{{ $isLecturer ? 'Mã giảng viên' : 'MSSV' }}</span>{{ $invitation->school_code }}</div>
        @if($user)
            <div><span class="detail-label">Tên đăng nhập</span><span class="accounts-email">{{ $user->login }}</span></div>
            <div><span class="detail-label">Ngày đăng ký</span>{{ $registeredAt ?? '—' }}</div>
            <div class="account-dialog-wide"><span class="detail-label">Phiếu</span><span class="metric-inline"><span class="metric-pair">Phiếu mượn: <strong>{{ $usage['borrow_requests'] }}</strong></span><span class="metric-pair">Chưa kết thúc: <strong>{{ $usage['open_borrowings'] }}</strong></span><span class="metric-pair">Vi phạm học kỳ này: <strong>{{ $limitStatus['count'] }}/{{ $limitStatus['limit'] }}</strong></span></span></div>
        @endif
    </div>
    @if($user)
        @include('accounts._manage', ['returnToList' => true])
        <button type="button" class="button-link-danger" data-account-revoke-start>Thu hồi tài khoản</button>
    @endif
</div>
@if($user)
    <div data-account-step="confirm" hidden>
        <h3 class="account-confirm-title">Thu hồi tài khoản?</h3>
        <p class="revoke-who"><strong>{{ $user->full_name }}</strong><span class="accounts-email">{{ $invitation->email }}</span></p>
        @if($usage['history'])
            <p class="account-confirm-text">Tài khoản đã có lịch sử nghiệp vụ. Thu hồi sẽ khóa đăng nhập, các phiếu cũ vẫn thuộc tài khoản này và Gmail được mở lại để đăng ký tài khoản mới.</p>
        @else
            <p class="account-confirm-text">Tài khoản chưa có phiếu hay lịch sử. Thu hồi sẽ xóa tài khoản này và mở lại Gmail để chủ Gmail đăng ký lại.</p>
        @endif
        @if($usage['open_borrowings'] > 0)
            <p class="account-confirm-text revoke-open">Còn {{ $usage['open_borrowings'] }} phiếu chưa kết thúc.</p>
        @endif
        <form method="post" action="{{ route('accounts.revoke', $invitation->id) }}" class="equipment-modal-actions account-confirm-actions" data-account-revoke-form>
            @csrf
            <input type="hidden" name="user_id" value="{{ $user->id }}">
            <input type="hidden" name="return_tab" value="{{ $invitation->account_type }}">
            <input type="hidden" name="return_q" value="">
            <input type="hidden" name="return_status" value="">
            <button type="button" data-account-revoke-back>Quay lại</button>
            <button type="submit" class="button-danger">Xác nhận thu hồi</button>
        </form>
    </div>
@endif
