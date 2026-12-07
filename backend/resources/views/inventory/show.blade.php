@extends('layout')
@section('title', 'Đợt kiểm kê #' . $session->id)
@section('content')
@php
    $conditionLabels = ['good' => 'Tốt', 'damaged' => 'Hỏng', 'unknown' => 'Chưa rõ'];
    $resolutionLabels = ['pending' => 'Chưa đếm', 'matched' => 'Khớp hồ sơ', 'discrepancy' => 'Có chênh lệch'];
    $eventLabels = ['opening' => 'Nhập tồn đầu', 'receipt' => 'Nhập thêm', 'transfer' => 'Chuyển tủ', 'handover' => 'Bàn giao mượn', 'return_good' => 'Trả tốt', 'return_damaged' => 'Trả hỏng', 'maintenance_start' => 'Bắt đầu sửa', 'maintenance_accept' => 'Nghiệm thu sửa'];
    $totalItems = $items->count();
    $countedItems = $items->whereNotNull('counted_quantity')->count();
    $discrepancyItems = $items->filter(fn ($i) => $i->difference !== null && $i->difference !== 0)->count();
    $matchedItems = $items->filter(fn ($i) => $i->counted_quantity !== null && $i->difference === 0)->count();
    $vnTime = fn ($value) => \Illuminate\Support\Carbon::parse($value, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s');
    $canEdit = $session->status === 'draft' && auth()->user()->canManageEquipment();
    $highlightedItems = $highlight ? $items->where('equipment_type_id', $highlight)->values() : collect();
@endphp

@include('partials.print-header', ['title' => 'BIÊN BẢN KIỂM KÊ THIẾT BỊ', 'code' => 'Đợt #' . $session->id])
<p class="no-print"><a class="button" href="/inventory-sessions">@include('partials.icon', ['name' => 'arrow-left'])<span>Danh sách đợt kiểm kê</span></a></p>

<div class="heading">
    <div>
        <h1>Đợt kiểm kê #{{ $session->id }}</h1>
        <p class="meta-strip">
            <span class="meta-item">Vị trí: <strong>{{ $session->room }} / {{ $session->location }}</strong></span>
            <span class="meta-item">Người lập: <strong>{{ $session->creator ?? 'Hệ thống' }}</strong></span>
            <span class="meta-item">Mở lúc: <strong>{{ $vnTime($session->started_at) }}</strong></span>
            @if($session->closed_at)
                <span class="meta-item">Đóng lúc: <strong>{{ $vnTime($session->closed_at) }}</strong></span>
            @endif
        </p>
    </div>
    <div class="heading-actions">
        <span class="tag {{ $session->status === 'closed' ? 'tag-closed' : 'tag-draft' }}">
            {{ $session->status === 'closed' ? 'Đã hoàn tất (chỉ xem)' : 'Đang kiểm kê' }}
        </span>
        @if($session->status === 'closed')
            <button type="button" class="no-print" data-print-report>@include('partials.icon', ['name' => 'printer'])<span>In biên bản kiểm kê</span></button>
        @endif
    </div>
</div>

<div class="summary-grid" aria-label="Tóm tắt đối soát">
    <div class="summary-card">
        <div class="summary-value">{{ $totalItems }}</div>
        <div class="summary-label">Tổng dòng</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $countedItems }}</div>
        <div class="summary-label">Đã đếm</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $matchedItems }}</div>
        <div class="summary-label">Khớp hồ sơ</div>
    </div>
    <div class="summary-card">
        <div class="summary-value {{ $discrepancyItems > 0 ? 'is-warn' : '' }}">{{ $discrepancyItems }}</div>
        <div class="summary-label">Chênh lệch</div>
    </div>
</div>

<section class="panel no-print">
    <h2>Tra nhanh loại thiết bị trong đợt</h2>
    <form class="filters" method="get" action="/qr" data-qr-form>
        <input type="hidden" name="session_id" value="{{ $session->id }}">
        <label>Mã loại hoặc mã QR<input type="search" name="code" placeholder="Nhập hoặc quét mã loại" required></label>
        <button class="primary">@include('partials.icon', ['name' => 'search'])<span>Định vị dòng</span></button>
        <button type="button" data-qr-open>@include('partials.icon', ['name' => 'qr-code-scan'])<span>Quét QR</span></button>
        @if($highlight)<a href="/inventory-sessions/{{ $session->id }}">Bỏ đánh dấu</a>@endif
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

@if($movements->isNotEmpty())
<section class="panel warn-panel">
    <h2>Biến động kho tại vị trí trong thời gian kiểm kê ({{ $movements->count() }})</h2>
    @foreach($movements as $move)
        <article class="activity-entry">
            <strong>{{ $eventLabels[$move->event_kind] ?? $move->event_kind }}</strong>
            <ul class="activity-kv-list">
                <li class="kv-inline"><span>Thiết bị</span><span>{{ $move->equipment_name }} (<span class="code">{{ $move->equipment_code }}</span>)</span></li>
                <li class="kv-inline"><span>Số lượng</span><span>{{ $move->quantity }}</span></li>
                @if($move->from_location && $move->to_location)
                    <li class="kv-inline"><span>Vị trí</span><span>{{ $move->from_room }} / {{ $move->from_location }} → {{ $move->to_room }} / {{ $move->to_location }}</span></li>
                @elseif($move->to_location)
                    <li class="kv-inline"><span>Vị trí</span><span>{{ $move->to_room }} / {{ $move->to_location }}</span></li>
                @elseif($move->from_location)
                    <li class="kv-inline"><span>Vị trí</span><span>{{ $move->from_room }} / {{ $move->from_location }}</span></li>
                @endif
            </ul>
            <div class="activity-meta"><span>{{ $move->actor_name ?? 'Hệ thống' }}</span><span>{{ $vnTime($move->happened_at) }}</span></div>
        </article>
    @endforeach
</section>
@endif

<section class="panel">
    <div class="heading">
        <h2>Chi tiết đối soát</h2>
        @if($canEdit)
            <form method="post" action="/inventory-sessions/{{ $session->id }}/close">
                @csrf
                <button class="primary">@include('partials.icon', ['name' => 'clipboard-check'])<span>Hoàn tất đợt kiểm kê</span></button>
            </form>
        @endif
    </div>
    @if($highlightedItems->count() > 1)
        <div class="condition-picks" role="region" aria-label="Chọn dòng tình trạng">
            <span>Loại này có {{ $highlightedItems->count() }} dòng tình trạng tại tủ, chọn đúng dòng để nhập số đếm:</span>
            @foreach($highlightedItems as $hi)
                <a class="button" href="#item-row-{{ $hi->id }}" data-pick-item="item-row-{{ $hi->id }}">
                    {{ $conditionLabels[$hi->physical_condition] ?? $hi->physical_condition }} (Hồ sơ: {{ $hi->expected_quantity }})
                </a>
            @endforeach
        </div>
    @endif
    <div class="scroll">
        <table>
            <thead>
                <tr>
                    <th>Mã loại</th>
                    <th>Loại thiết bị</th>
                    <th>Tình trạng</th>
                    <th class="num">Hồ sơ</th>
                    <th>Thực đếm</th>
                    <th class="num">Chênh lệch</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr id="item-row-{{ $item->id }}" class="{{ $highlight === (int) $item->equipment_type_id ? 'row-highlight' : '' }}">
                        <td class="code">{{ $item->code }}</td>
                        <td>
                            <a href="/equipment/{{ $item->equipment_type_id }}">{{ $item->name }}</a>
                            @if($item->counted_at)
                                <small>Đếm bởi {{ $item->counter_name ?? 'Hệ thống' }} lúc {{ \Illuminate\Support\Carbon::parse($item->counted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                        </td>
                        <td>{{ $conditionLabels[$item->physical_condition] ?? $item->physical_condition }}</td>
                        <td class="num">{{ $item->expected_quantity }}</td>
                        <td>
                            @if($canEdit)
                                <form class="inline-count" method="post" action="/inventory-sessions/{{ $session->id }}/items/{{ $item->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="revision" value="{{ $item->revision }}">
                                    <input type="number" name="counted_quantity" min="0" max="4294967295" step="1" value="{{ $item->counted_quantity }}" placeholder="Chưa đếm">
                                    <button>Lưu</button>
                                </form>
                            @else
                                {{ $item->counted_quantity === null ? 'Chưa đếm' : $item->counted_quantity }}
                            @endif
                        </td>
                        <td class="num">
                            @if($item->difference === null)
                                —
                            @elseif($item->difference > 0)
                                +{{ $item->difference }} (Thừa {{ $item->difference }})
                            @elseif($item->difference < 0)
                                {{ $item->difference }} (Thiếu {{ abs($item->difference) }})
                            @else
                                0
                            @endif
                        </td>
                        <td>
                            <span class="tag {{ $item->resolution_status === 'discrepancy' ? 'tag-warn' : ($item->resolution_status === 'matched' ? 'tag-ok' : 'tag-draft') }}">
                                {{ $resolutionLabels[$item->resolution_status] ?? $item->resolution_status }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($session->status === 'closed')
        <div class="print-only report-sign">
            <p>Người lập biên bản</p>
            <p class="report-sign-hint">Ký và ghi rõ họ tên</p>
            <p class="report-sign-name">{{ $session->creator ?? 'Hệ thống' }}</p>
        </div>
    @endif
</section>
<script src="/print-report.js" defer></script>
<script src="/jsqr.min.js" defer></script>
<script src="/qr-scanner.js" defer></script>
@endsection
