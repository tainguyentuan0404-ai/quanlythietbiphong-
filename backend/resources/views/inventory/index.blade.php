@extends('layout')
@section('title', 'Kiểm kê thiết bị')
@section('content')
<div class="heading">
    <h1>Kiểm kê thiết bị</h1>
</div>

<div class="stock-actions-grid">
<section class="panel">
    <h2>Tra nhanh bằng mã loại / mã QR</h2>
    <form class="filters qr-lookup" method="get" action="/qr" data-qr-form>
        <label>Mã loại hoặc mã QR<input type="search" name="code" value="{{ old('code') }}" placeholder="Ví dụ: TB-L001" required></label>
        <button class="primary">Tra cứu</button>
        <button type="button" data-qr-open>@include('partials.icon', ['name' => 'qr-code-scan'])<span>Quét QR</span></button>
    </form>
    <div class="qr-box" data-qr-box hidden>
        <div class="qr-bar">
            <span data-qr-status></span>
            <button type="button" data-qr-close>Đóng camera</button>
        </div>
        <video class="qr-video" data-qr-video playsinline muted></video>
        <canvas data-qr-canvas hidden></canvas>
    </div>
    <p class="errors" data-qr-error role="alert" hidden></p>
</section>

@if(auth()->user()->canManageEquipment())
<section class="panel">
    <h2>Lập đợt kiểm kê theo vị trí</h2>
    <form class="filters" method="post" action="/inventory-sessions">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label>Phòng / vị trí<select name="location_id" required>
            <option value="">Chọn vị trí kiểm kê</option>
            @foreach($locations as $location)
                <option value="{{ $location->id }}" @selected(old('location_id') == $location->id)>{{ $location->room }} / {{ $location->name }}</option>
            @endforeach
        </select></label>
        <button class="primary">Tạo đợt kiểm kê</button>
    </form>
</section>
@endif
</div>

<section class="panel">
    <h2>Danh sách đợt kiểm kê</h2>
    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr>
                    <th>Đợt</th>
                    <th>Phòng / vị trí</th>
                    <th>Người lập</th>
                    <th>Bắt đầu</th>
                    <th>Trạng thái</th>
                    <th class="num">Đã đếm</th>
                    <th class="num">Mục bị lệch</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $session)
                    <tr>
                        <td data-label="Đợt" class="code">#{{ $session->id }}</td>
                        <td data-label="Phòng / vị trí">{{ $session->room }}<small>{{ $session->location }}</small></td>
                        <td data-label="Người lập">{{ $session->creator ?? 'Hệ thống' }}</td>
                        <td data-label="Bắt đầu">{{ \App\Support\LocalTime::format($session->started_at) }}</td>
                        <td data-label="Trạng thái" class="col-nowrap">
                            <span class="tag {{ $session->status === 'closed' ? 'tag-closed' : 'tag-draft' }}">
                                {{ $session->status === 'closed' ? 'Đã hoàn tất' : 'Đang kiểm kê' }}
                            </span>
                        </td>
                        <td data-label="Đã đếm" class="num">{{ (int) $session->counted_items }} / {{ (int) $session->total_items }}</td>
                        <td data-label="Mục bị lệch" class="num">{{ (int) $session->discrepancy_items }}</td>
                        <td class="col-nowrap"><a href="/inventory-sessions/{{ $session->id }}">{{ $session->status === 'closed' ? 'Xem lại' : 'Nhập số đếm' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8">Chưa có đợt kiểm kê nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<script src="/jsqr.min.js" defer></script>
<script src="/qr-scanner.js" defer></script>
@endsection
