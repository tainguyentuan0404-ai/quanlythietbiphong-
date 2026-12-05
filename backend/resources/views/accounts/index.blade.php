@extends('layout')
@section('title', 'Quản lý tài khoản')
@section('content')
@php
    $statusOf = fn ($row) => $row->login === null ? ['Chưa đăng ký', ''] : ($row->is_active ? ['Đang hoạt động', 'tag-ok'] : ['Đã khóa', 'tag-warn']);
@endphp
<div class="heading"><h1>Quản lý tài khoản</h1></div>
<section class="panel accounts-panel">
    <p class="hint">Danh sách suất đăng ký trường cấp cho sinh viên và giảng viên. Mở một dòng để xem phiếu và thu hồi tài khoản đăng ký nhầm.</p>
    <form class="filters" method="get" action="{{ route('accounts.index') }}">
        <label>Tìm tài khoản<input type="search" name="q" value="{{ request('q') }}" placeholder="Tên, mã trường hoặc Gmail" maxlength="254"></label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Tìm kiếm</span></button>
            <a class="button" href="{{ route('accounts.index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>
    <div class="scroll"><table class="accounts-table">
        <thead><tr><th>Họ tên</th><th>Gmail</th><th>Mã trường</th><th>Nhóm</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @forelse($rows as $row)
                @php [$statusLabel, $statusClass] = $statusOf($row); @endphp
                <tr>
                    <td><a class="equip-name" href="{{ route('accounts.show', $row->id) }}">{{ $row->full_name ?? 'Chưa đăng ký' }}</a>@if($row->login)<small class="equip-meta">{{ $row->login }}</small>@endif</td>
                    <td class="accounts-email">{{ $row->email }}</td>
                    <td><span class="code">{{ $row->school_code }}</span></td>
                    <td>{{ $types[$row->account_type] ?? $row->account_type }}</td>
                    <td><span class="tag status-tag {{ $statusClass }}">{{ $statusLabel }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5">Chưa có suất phù hợp.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
