@extends('layout')
@section('title', 'Quản lý tài khoản')
@section('content')
@php
    $statusOf = fn ($row) => $row->login === null ? ['Chưa đăng ký', ''] : ($row->is_active ? ['Đang hoạt động', 'tag-ok'] : ['Đã khóa', 'tag-warn']);
    $tabs = ['student' => 'Gmail sinh viên', 'lecturer' => 'Gmail giảng viên'];
    $statuses = ['pending' => 'Chưa đăng ký', 'active' => 'Đang hoạt động', 'locked' => 'Đã khóa'];
@endphp
@php
    $invitationMode = session('_invitation_modal');
    $invitationErrors = array_merge($errors->get('invitation'), $errors->get('lines'), $errors->get('file'), $errors->get('return_tab'));
    $singleType = old('account_type', $tab);
@endphp
<div class="heading">
    <h1>Quản lý tài khoản</h1>
    <a class="button primary" href="#invitation-dialog" data-open-equipment-modal="invitation-dialog">@include('partials.icon', ['name' => 'plus-lg'])<span>Cấp suất Gmail</span></a>
</div>
<nav class="account-tabs" aria-label="Nhóm Gmail">
    @foreach($tabs as $key => $label)
        <a href="{{ route('accounts.index', array_filter(['tab' => $key, 'status' => $status])) }}" @if($tab === $key) aria-current="page"@endif>{{ $label }}</a>
    @endforeach
</nav>
<section class="panel accounts-panel">
    <form class="filters" method="get" action="{{ route('accounts.index') }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>Tìm tài khoản<input type="search" name="q" value="{{ request('q') }}" placeholder="Tên, mã trường hoặc Gmail" maxlength="254"></label>
        <label>Trạng thái<select name="status">
            <option value="">Tất cả</option>
            @foreach($statuses as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route('accounts.index', ['tab' => $tab]) }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>
    <div class="scroll"><table class="accounts-table">
        <thead><tr><th>Gmail</th><th>{{ $tab === 'lecturer' ? 'Mã giảng viên' : 'MSSV' }}</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                @php [$statusLabel, $statusClass] = $statusOf($row); @endphp
                <tr>
                    <td><a class="equip-name accounts-email" href="{{ route('accounts.show', $row->id) }}" data-account-link aria-haspopup="dialog">{{ $row->email }}</a></td>
                    <td><span class="code">{{ $row->school_code }}</span></td>
                    <td><span class="tag status-tag {{ $statusClass }}">{{ $statusLabel }}</span></td>
                </tr>
            @empty
                <tr><td colspan="3">Chưa có Gmail phù hợp.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($rows->total() > 0)
        <div class="pagination-summary">
            <span>Hiển thị {{ $rows->firstItem() }}–{{ $rows->lastItem() }} trong {{ $rows->total() }} tài khoản</span>
            {{ $rows->links() }}
        </div>
    @endif
</section>
<dialog id="invitation-dialog" class="equipment-modal account-dialog invitation-dialog" data-equipment-dialog aria-labelledby="invitation-dialog-title" @if($invitationMode) open data-initial-open="1" @endif>
    <div class="equipment-modal-card">
        <div class="equipment-modal-head">
            <h2 id="invitation-dialog-title">Cấp suất Gmail</h2>
            <button type="button" class="equipment-modal-close" data-close-equipment-modal aria-label="Đóng hộp thoại">@include('partials.icon', ['name' => 'x-lg', 'size' => 16])</button>
        </div>
        @if($invitationMode && $invitationErrors !== [])
            <div class="errors" role="alert">
                <p>Chưa ghi suất nào. Sửa các mục sau rồi gửi lại:</p>
                <ul>@foreach($invitationErrors as $problem)<li>{{ $problem }}</li>@endforeach</ul>
            </div>
        @endif
        <form class="fields invitation-form" method="post" action="{{ route('accounts.invitations.store') }}" data-equipment-modal-form>
            @csrf
            <h3>Thêm một suất</h3>
            <label>Nhóm<select name="account_type">
                <option value="student" @selected($singleType === 'student')>Sinh viên</option>
                <option value="lecturer" @selected($singleType === 'lecturer')>Giảng viên</option>
            </select></label>
            <label>Mã trường<input name="school_code" value="{{ $invitationMode === 'single' ? old('school_code') : '' }}" placeholder="DHSV12345678 hoặc DHGV1234567" maxlength="32" required></label>
            <label>Gmail<input type="email" name="email" value="{{ $invitationMode === 'single' ? old('email') : '' }}" maxlength="254" required></label>
            <div class="equipment-modal-actions">
                <button class="primary" type="submit" data-equipment-modal-submit>@include('partials.icon', ['name' => 'check2-all'])<span>Cấp suất</span></button>
            </div>
        </form>
        <form class="fields invitation-form" method="post" action="{{ route('accounts.invitations.import') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="return_tab" value="{{ $tab }}">
            <h3>Nhập danh sách</h3>
            <p class="hint">Định dạng: sv/gv, mã trường, Gmail (tối đa 500 dòng).</p>
            <label>Dán danh sách<textarea name="lines" rows="5" placeholder="sv,DHSV12345678,ten@gmail.com">{{ $invitationMode === 'import' ? old('lines') : '' }}</textarea></label>
            <label>Hoặc chọn tệp CSV<input type="file" name="file" accept=".csv,text/csv"></label>
            <div class="equipment-modal-actions">
                <button class="primary" type="submit">@include('partials.icon', ['name' => 'files'])<span>Cấp theo danh sách</span></button>
                <button type="button" class="button" data-close-equipment-modal>Đóng</button>
            </div>
        </form>
    </div>
</dialog>
<dialog id="account-dialog" class="equipment-modal account-dialog" aria-labelledby="account-dialog-title">
    <div class="equipment-modal-card" data-account-dialog-body></div>
</dialog>
<script src="/equipment-modal.js?v={{ filemtime(public_path('equipment-modal.js')) }}" defer></script>
<script src="/accounts-dialog.js?v={{ filemtime(public_path('accounts-dialog.js')) }}" defer></script>
@endsection
