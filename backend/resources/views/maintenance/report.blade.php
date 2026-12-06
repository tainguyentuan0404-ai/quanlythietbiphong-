@php
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Chi tiết báo hỏng')
@section('content')
<div class="heading">
    <div>
        <h1>Báo cáo hư hỏng #{{ $report->id }}</h1>
        <span class="tag {{ in_array($report->status, ['open', 'in_progress'], true) ? 'tag-warn' : 'tag-ok' }}">
            {{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}
        </span>
    </div>
    <div class="filters">
        @if($canManage && $remainingQuantity > 0 && in_array($report->status, ['open', 'in_progress'], true))
            <a class="button primary" href="{{ route('maintenance.jobs.create', $report->id) }}">@include('partials.icon', ['name' => 'wrench-adjustable'])<span>Lập lịch bảo trì (còn {{ $remainingQuantity }})</span></a>
        @endif
        <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại danh sách</span></a>
    </div>
</div>

<section class="panel">
    <h2>Thông tin báo cáo</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Thiết bị</span><span class="entity-stack"><strong>{{ $report->equipment_name }}</strong><span class="code">{{ $report->equipment_code }}</span></span></div>
        <div><span class="detail-label">Số lượng hỏng được báo</span><strong>{{ $report->quantity }}</strong></div>
        <div><span class="detail-label">Người báo</span><strong>{{ $report->reporter_name }}</strong></div>
        <div><span class="detail-label">Thời điểm báo</span><strong>{{ \Illuminate\Support\Carbon::parse($report->reported_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        @if($report->source_balance_id)
            <div>
                <span class="detail-label">Vị trí / nguồn tồn kho</span>
                <strong>{{ $report->room_name ?? '—' }} / {{ $report->location_name ?? '—' }}</strong>
                <small>Balance #{{ $report->source_balance_id }}</small>
            </div>
        @endif
        @if($report->handover_item_id)
            <div><span class="detail-label">Nguồn thiết bị đang mượn</span><strong>Dòng bàn giao #{{ $report->handover_item_id }}</strong></div>
        @endif
        @if($report->request_id)
            <div><span class="detail-label">Phiếu mượn liên quan</span><strong><a href="{{ route($canManage ? 'borrowing.show' : $borrowingRoutePrefix . 'show', $report->request_id) }}">#{{ $report->request_id }}</a></strong></div>
            <div><span class="detail-label">Người mượn</span><strong @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name ?? '—' }}</strong></div>
        @endif
        @if($report->return_item_id)
            <div><span class="detail-label">Nguồn thiết bị trả</span><strong>Dòng trả #{{ $report->return_item_id }}</strong></div>
            <div><span class="detail-label">Tình trạng xác nhận khi trả</span><strong>{{ $report->returned_damaged_quantity ?? 0 }} chiếc hỏng</strong></div>
            @if($report->return_received_at)
                <div><span class="detail-label">Thời điểm xác nhận trả</span><strong>{{ \Illuminate\Support\Carbon::parse($report->return_received_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
            @endif
        @endif
    </div>
    <h3>Mô tả sự cố</h3>
    <p>{{ $report->description }}</p>
</section>

<section class="panel">
    <h2>Công việc bảo trì liên quan</h2>
    @forelse($jobs as $job)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>
                    @if($canManage)
                        <a href="{{ route('maintenance.jobs.show', $job->id) }}">Công việc #{{ $job->id }}</a>
                    @else
                        Công việc #{{ $job->id }}
                    @endif
                    <span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$job->status] ?? $job->status }}</span>
                </strong>
                <span class="muted">Kỹ thuật viên: {{ $job->technician_name ?? 'Chưa phân công' }}</span>
            </div>
            <p class="metric-inline"><span class="metric-pair">Số lượng <strong>{{ $job->quantity }}</strong></span><span class="metric-pair">Đã sửa <strong>{{ $job->repaired_quantity }}</strong></span><span class="metric-pair">Còn hỏng <strong>{{ $job->damaged_quantity }}</strong></span><span class="metric-pair">Thanh lý <strong>{{ $job->retired_quantity }}</strong></span></p>
            @if($job->room_name || $job->location_name)
                <small>Vị trí đang phân công: {{ $job->room_name ?? '—' }} / {{ $job->location_name ?? '—' }}</small>
            @endif
            @if($job->planned_at)
                <small>Dự kiến: {{ \Illuminate\Support\Carbon::parse($job->planned_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
            @endif
            @if($job->started_at)
                <small>Bắt đầu: {{ \Illuminate\Support\Carbon::parse($job->started_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
            @endif
            @if($job->accepted_at)
                <small>Nghiệm thu: {{ \Illuminate\Support\Carbon::parse($job->accepted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có công việc bảo trì cho báo cáo này.</p>
    @endforelse
</section>

<section class="panel">
    <h2>Lịch sử báo cáo</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="activity-meta"><span>{{ $activity->actor_name ?? 'Hệ thống' }}</span><span>{{ \Illuminate\Support\Carbon::parse($activity->happened_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</span></span>
            </div>
            @if($activity->details)
                <details>
                    <summary>Chi tiết xử lý</summary>
                    <pre>{{ json_encode($activity->details, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </details>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có lịch sử báo cáo.</p>
    @endforelse
</section>
@endsection
