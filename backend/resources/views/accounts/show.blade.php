@extends('layout')
@section('title', 'Tài khoản '.$invitation->school_code)
@section('content')
@php
    $isLecturer = $invitation->account_type === 'lecturer';
    $status = $user ? ($user->is_active ? ['Đang hoạt động', 'tag-ok'] : ['Đã khóa', 'tag-warn']) : ['Chưa đăng ký', ''];
@endphp
<p><a href="{{ route('accounts.index') }}">Quản lý tài khoản</a></p>
<div class="heading"><h1>Tài khoản</h1></div>
<section class="panel">
    <div class="detail-grid">
        <div><span class="detail-label">{{ $isLecturer ? 'Gmail giảng viên' : 'Gmail sinh viên' }}</span><span class="accounts-email">{{ $invitation->email }}</span></div>
        <div><span class="detail-label">{{ $isLecturer ? 'Mã giảng viên' : 'MSSV' }}</span>{{ $invitation->school_code }}</div>
        <div><span class="detail-label">Trạng thái</span><span class="tag status-tag {{ $status[1] }}">{{ $status[0] }}</span></div>
        @if($user)
            <div><span class="detail-label">Họ tên</span>{{ $user->full_name }}</div>
            <div><span class="detail-label">Tên đăng nhập</span>{{ $user->login }}</div>
            <div><span class="detail-label">Đăng ký lúc</span>{{ $registeredAt ?? '—' }}</div>
            <div><span class="detail-label">Phiếu mượn</span>{{ $usage['borrow_requests'] }} phiếu</div>
            <div><span class="detail-label">Phiếu chưa kết thúc</span>{{ $usage['open_borrowings'] }} phiếu</div>
            <div><span class="detail-label">Vi phạm học kỳ này</span>{{ $limitStatus['count'] }}/{{ $limitStatus['limit'] }}</div>
        @endif
    </div>
    @if($user)
        @include('accounts._manage')
        <button type="button" class="button-link-danger" data-revoke-open aria-haspopup="dialog" aria-controls="revoke-dialog">Thu hồi tài khoản</button>
    @endif
</section>
@if($user)
    <dialog id="revoke-dialog" class="equipment-modal revoke-dialog" aria-labelledby="revoke-title" aria-describedby="revoke-desc">
        <div class="equipment-modal-card">
            <h2 id="revoke-title">Thu hồi tài khoản?</h2>
            <p class="revoke-who"><strong>{{ $user->full_name }}</strong><span class="accounts-email">{{ $invitation->email }}</span></p>
            <div id="revoke-desc">
                @if($usage['history'])
                    <p>Tài khoản đã có lịch sử nghiệp vụ. Thu hồi sẽ khóa đăng nhập, các phiếu cũ vẫn thuộc tài khoản này và Gmail được mở lại để đăng ký tài khoản mới.</p>
                @else
                    <p>Tài khoản chưa có phiếu hay lịch sử. Thu hồi sẽ xóa tài khoản này và mở lại Gmail để chủ Gmail đăng ký lại.</p>
                @endif
                @if($usage['open_borrowings'] > 0)
                    <p class="revoke-open">Còn {{ $usage['open_borrowings'] }} phiếu chưa kết thúc.</p>
                @endif
            </div>
            <form method="post" action="{{ route('accounts.revoke', $invitation->id) }}" class="equipment-modal-actions" data-revoke-form>
                @csrf
                <input type="hidden" name="user_id" value="{{ $user->id }}">
                <button type="button" data-revoke-cancel autofocus>Quay lại</button>
                <button type="submit" class="button-danger">Xác nhận thu hồi</button>
            </form>
        </div>
    </dialog>
    <script src="/account-revoke.js?v={{ filemtime(public_path('account-revoke.js')) }}" defer></script>
@endif
@endsection
