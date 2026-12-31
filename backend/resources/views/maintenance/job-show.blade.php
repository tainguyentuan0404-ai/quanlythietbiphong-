@extends('layout')
@section('title', 'Chi tiết công việc bảo trì')
@section('content')
@php
    $stockState = fn ($condition, $use) => (['good' => 'Tốt', 'damaged' => 'Hỏng', 'unknown' => 'Chưa rõ'][$condition] ?? 'Không rõ').', '.(['ready' => 'sẵn sàng', 'blocked' => 'chờ xử lý', 'maintenance' => 'đang bảo trì', 'retired' => 'bỏ luôn'][$use] ?? 'không rõ');
@endphp
<div class="heading">
    <div class="heading-title">
        <h1>Công việc bảo trì #{{ $job->id }}</h1>
        <span @class(['tag', 'status-tag', 'tag-pending' => $job->status === 'in_progress'])>{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã sửa xong'][$job->status] ?? $job->status }}</span>
    </div>
    <div class="heading-actions">
        <a class="button" href="{{ route('maintenance.jobs.index') }}">Danh sách công việc</a>
    </div>
</div>

<section class="panel">
    <h2>Thông tin công việc</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Báo cáo hư hỏng</span><strong><a href="{{ route('maintenance.reports.show', $job->damage_report_id) }}">#{{ $job->damage_report_id }}</a></strong></div>
        <div><span class="detail-label">Thiết bị</span><span class="entity-stack"><strong>{{ $job->equipment_name }}</strong><span class="code">{{ $job->equipment_code }}</span></span></div>
        <div><span class="detail-label">Số lượng công việc</span><strong>{{ $job->quantity }} / {{ $job->report_quantity }} chiếc được báo hỏng</strong></div>
        <div><span class="detail-label">Người phụ trách</span><strong>{{ $job->technician_name ?? 'Chưa giao' }}</strong></div>
        <div><span class="detail-label">Thời gian dự kiến</span><strong>{{ $job->planned_at ? \App\Support\LocalTime::format($job->planned_at) : 'Chưa đặt lịch' }}</strong></div>
        <div><span class="detail-label">Thời điểm bắt đầu</span><strong>{{ $job->started_at ? \App\Support\LocalTime::format($job->started_at) : 'Chưa bắt đầu' }}</strong></div>
        <div><span class="detail-label">Thời điểm sửa xong</span><strong>{{ $job->accepted_at ? \App\Support\LocalTime::format($job->accepted_at) : 'Chưa sửa xong' }}</strong></div>
        <div><span class="detail-label">Thời lượng thực hiện</span><strong>{{ $executionDuration ?? 'Chưa bắt đầu' }}</strong></div>
        <div><span class="detail-label">Tủ đang để</span><strong>{{ $job->room_name ? $job->room_name.' / '.$job->location_name : 'Thiết bị chưa có trong kho' }}</strong></div>
        <div><span class="detail-label">Tiến độ kết quả</span><strong>{{ $job->repaired_quantity + $job->damaged_quantity + $job->retired_quantity }} / {{ $job->quantity }} thiết bị đã có kết quả</strong></div>
        <div><span class="detail-label">Kết quả hiện tại</span><span class="metric-inline"><span class="metric-pair">Đã sửa <strong>{{ $job->repaired_quantity }}</strong></span><span class="metric-pair">Chưa sửa được <strong>{{ $job->damaged_quantity }}</strong></span><span class="metric-pair">Bỏ luôn <strong>{{ $job->retired_quantity }}</strong></span></span></div>
        <div><span class="detail-label">Chi phí bảo trì</span><strong>{{ $job->cost_amount !== null ? number_format((float) $job->cost_amount, fmod((float) $job->cost_amount, 1.0) == 0.0 ? 0 : 2, ',', '.').' đ' : 'Chưa ghi nhận' }}</strong></div>
        @if($job->request_id)
            <div><span class="detail-label">Phiếu mượn liên quan</span><strong><a href="{{ route('borrowing.show', $job->request_id) }}">#{{ $job->request_id }}</a></strong></div>
        @endif
    </div>
    <h3>Mô tả báo hỏng</h3>
    <p>{{ $job->report_description }}</p>
</section>

@if($canUpdateProgress && in_array($job->status, ['scheduled', 'in_progress'], true))
    <form class="panel borrowing-form" method="post" action="{{ route('maintenance.jobs.progress', $job->id) }}">
        @csrf
        <h2>Kết quả sửa</h2>
        <div class="detail-grid">
            <label for="repaired-quantity">Số lượng sửa thành công
                <input id="repaired-quantity" type="number" name="repaired_quantity"@error('repaired_quantity') aria-invalid="true"@enderror min="0" max="{{ $job->quantity }}" step="1" value="{{ old('repaired_quantity', $job->repaired_quantity) }}" required>
                @error('repaired_quantity')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            </label>
            <label for="damaged-quantity">Số lượng chưa sửa được
                <input id="damaged-quantity" type="number" name="damaged_quantity"@error('damaged_quantity') aria-invalid="true"@enderror min="0" max="{{ $job->quantity }}" step="1" value="{{ old('damaged_quantity', $job->damaged_quantity) }}" required>
                @error('damaged_quantity')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            </label>
            <label for="retired-quantity">Số lượng bỏ luôn
                <input id="retired-quantity" type="number" name="retired_quantity"@error('retired_quantity') aria-invalid="true"@enderror min="0" max="{{ $job->quantity }}" step="1" value="{{ old('retired_quantity', $job->retired_quantity) }}" required>
                @error('retired_quantity')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            </label>
            <label for="cost-amount">Chi phí bảo trì (nếu có)
                <input id="cost-amount" type="number" name="cost_amount"@error('cost_amount') aria-invalid="true"@enderror min="0" max="9999999999.99" step="0.01" value="{{ old('cost_amount', $job->cost_amount) }}">
                @error('cost_amount')<small class="field-error" role="alert">{{ $message }}</small>@enderror
            </label>
        </div>
        @error('job')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <div class="borrowing-form-actions">
            <button @class(['primary' => !$canAccept]) type="submit">Lưu tiến độ</button>
            @if($canAccept)
                <button class="primary" type="submit" name="accept" value="1" onclick="return confirm('Lưu kết quả, xác nhận sửa xong và cập nhật tồn kho?')">Lưu và xác nhận sửa xong</button>
            @endif
        </div>
    </form>
@endif

@if($canAccept && $job->status === 'in_progress')
    <section class="panel">
        <h2>Xác nhận sửa xong</h2>
        @if((int) $job->repaired_quantity + (int) $job->damaged_quantity + (int) $job->retired_quantity === (int) $job->quantity)
            <form method="post" action="{{ route('maintenance.jobs.accept', $job->id) }}" onsubmit="return confirm('Xác nhận sửa xong và cập nhật tồn kho theo kết quả bảo trì?')">
                @csrf
                @error('job')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <button class="primary" type="submit">Xác nhận sửa xong</button>
            </form>
        @else
            <p class="hint">Cần nhập kết quả cho đủ {{ $job->quantity }} thiết bị trước khi xác nhận sửa xong. Hiện đã có kết quả {{ $job->repaired_quantity + $job->damaged_quantity + $job->retired_quantity }}.</p>
        @endif
    </section>
@endif

<section class="panel">
    <h2>Đồ chuyển đi đâu</h2>
    @if($movements->isNotEmpty())
        @foreach($movements as $movement)
            <article class="activity-entry">
                <p>{{ $movement->quantity }} chiếc chuyển từ <strong>{{ $stockState($movement->source_condition, $movement->source_use_state) }}</strong> sang <strong>{{ $stockState($movement->physical_condition, $movement->use_state) }}</strong> tại {{ $movement->room_name }} / {{ $movement->location_name }}.</p>
                <small>{{ \App\Support\LocalTime::format($movement->happened_at) }}</small>
            </article>
        @endforeach
    @else
        <p class="muted">Chưa chuyển đi đâu.</p>
    @endif
</section>

<section class="panel">
    <h2>Lịch sử công việc</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="activity-meta"><span>{{ $activity->actor_name ?? 'Hệ thống' }}</span><span>{{ \App\Support\LocalTime::format($activity->happened_at) }}</span></span>
            </div>
            @if($activity->summary_items)
                <ul class="activity-kv-list">
                    @foreach($activity->summary_items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có lịch sử công việc.</p>
    @endforelse
</section>
@endsection
