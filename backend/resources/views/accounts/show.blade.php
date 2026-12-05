@extends('layout')
@section('title', 'Tài khoản '.$invitation->school_code)
@section('content')
<p><a href="{{ route('accounts.index') }}">Quản lý tài khoản</a></p>
<div class="heading"><div><h1>{{ $user->full_name ?? 'Suất chưa đăng ký' }}</h1><span class="code">{{ $invitation->school_code }}</span></div></div>
<section class="panel">
    <h2>Suất trường cấp</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Gmail</span><span class="accounts-email">{{ $invitation->email }}</span></div>
        <div><span class="detail-label">Mã trường</span>{{ $invitation->school_code }}</div>
        <div><span class="detail-label">Nhóm</span>{{ $types[$invitation->account_type] ?? $invitation->account_type }}</div>
    </div>
</section>
@if($user)
    <section class="panel">
        <h2>Tài khoản đang dùng suất</h2>
        <div class="detail-grid">
            <div><span class="detail-label">Họ tên</span>{{ $user->full_name }}</div>
            <div><span class="detail-label">Tên đăng nhập</span>{{ $user->login }}</div>
            <div><span class="detail-label">Trạng thái</span><span class="tag status-tag {{ $user->is_active ? 'tag-ok' : 'tag-warn' }}">{{ $user->is_active ? 'Đang hoạt động' : 'Đã khóa' }}</span></div>
            <div><span class="detail-label">Đăng ký lúc</span>{{ $invitation->used_at ? \Illuminate\Support\Carbon::parse($invitation->used_at)->format('d/m/Y H:i') : '—' }}</div>
            <div><span class="detail-label">Phiếu mượn</span>{{ $usage['borrow_requests'] }} phiếu</div>
            <div><span class="detail-label">Phiếu chưa kết thúc</span>{{ $usage['open_borrowings'] }} phiếu</div>
        </div>
    </section>
    <section class="panel warn-panel">
        <h2>Thu hồi tài khoản đăng ký nhầm</h2>
        @if($usage['history'])
            <p class="hint">Tài khoản đã có lịch sử nghiệp vụ. Thu hồi sẽ khóa đăng nhập, giữ các phiếu cũ cho tài khoản này và mở lại Gmail để chủ Gmail tạo tài khoản mới. Phiếu chưa kết thúc cần đối soát riêng.</p>
        @else
            <p class="hint">Tài khoản chưa có phiếu hay lịch sử. Thu hồi sẽ xóa tài khoản này và mở lại Gmail để chủ Gmail đăng ký lại.</p>
        @endif
        <form method="post" action="{{ route('accounts.revoke', $invitation->id) }}" onsubmit="return confirm(@js('Thu hồi tài khoản '.$user->full_name.' ('.$invitation->email.') và mở lại suất Gmail?'))">
            @csrf
            <input type="hidden" name="user_id" value="{{ $user->id }}">
            <button type="submit" class="button-danger">Thu hồi tài khoản {{ $user->full_name }} · {{ $invitation->email }}</button>
        </form>
    </section>
@else
    <section class="panel"><p class="hint">Suất này chưa được đăng ký. Chủ Gmail có thể tự tạo tài khoản từ màn hình đăng nhập.</p></section>
@endif
@endsection
