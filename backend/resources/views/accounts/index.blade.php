@extends('layout')
@section('title', 'Quản lý tài khoản')
@section('content')
@php
    $statusOf = fn ($row) => $row->login === null ? ['Chưa đăng ký', ''] : ($row->is_active ? ['Đang hoạt động', 'tag-ok'] : ['Đã khóa', 'tag-warn']);
    $tabs = ['student' => 'Gmail sinh viên', 'lecturer' => 'Gmail giảng viên'];
@endphp
<div class="heading"><h1>Quản lý tài khoản</h1></div>
<nav class="account-tabs" aria-label="Nhóm Gmail">
    @foreach($tabs as $key => $label)
        <a href="{{ route('accounts.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page"@endif>{{ $label }}</a>
    @endforeach
</nav>
<section class="panel accounts-panel">
    <form class="filters" method="get" action="{{ route('accounts.index') }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>Tìm tài khoản<input type="search" name="q" value="{{ request('q') }}" placeholder="Tên, mã trường hoặc Gmail" maxlength="254"></label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Tìm kiếm</span></button>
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
</section>
<dialog id="account-dialog" class="equipment-modal account-dialog" aria-labelledby="account-dialog-title">
    <div class="equipment-modal-card" data-account-dialog-body></div>
</dialog>
<script src="/accounts-dialog.js?v={{ filemtime(public_path('accounts-dialog.js')) }}" defer></script>
@endsection
