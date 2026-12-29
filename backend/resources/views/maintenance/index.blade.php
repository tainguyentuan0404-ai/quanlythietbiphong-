@php
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', $canManage ? 'Báo hỏng & Bảo trì' : 'Báo hỏng của tôi')
@section('content')
<div class="heading">
    <h1>{{ $canManage ? 'Báo hỏng & Bảo trì' : 'Báo hỏng của tôi' }}</h1>
    <div class="heading-actions">
        @if($canManage)
            <a class="button" href="{{ route('maintenance.jobs.index') }}">Lịch công việc bảo trì</a>
            <a class="button" href="{{ route('maintenance.loss-cases.index') }}">Theo dõi thiết bị thất lạc</a>
        @endif
        <a class="button primary" href="{{ route($maintenanceRoutePrefix . 'reports.create') }}">Báo hỏng thiết bị</a>
    </div>
</div>

@if($canManage)
<div class="summary-strip" style="--kpi-cols: 4" aria-label="Thống kê báo hỏng và bảo trì">
    <div class="summary-item"><strong>{{ $reportCount }}</strong><span>Tổng báo cáo</span></div>
    <div class="summary-item"><strong>{{ $awaitingAcceptanceCount }}</strong><span>Chưa nghiệm thu</span></div>
    <div class="summary-item"><strong>{{ $acceptedThisMonthCount }}</strong><span>Nghiệm thu tháng</span></div>
    <div class="summary-item"><strong>{{ $retiredQuantity }}</strong><span>Thanh lý</span></div>
</div>
@endif

<section class="panel">
    @if($canManage)
    <form class="filters" method="get" action="{{ route($maintenanceRoutePrefix . 'index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã, tên thiết bị, người báo, mô tả">
        </label>
        <label>Trạng thái báo cáo
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$status] ?? $status }}</option>
                @endforeach
            </select>
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">Đặt lại</a>
        </div>
    </form>
    @endif

    @if(!$canManage && $reports->isEmpty())
        <div class="empty-state">
            <strong>Bạn chưa báo hỏng thiết bị nào</strong>
        </div>
    @else

    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr>
                    <th>Mã báo cáo</th>
                    <th>Thiết bị sự cố</th>
                    <th>Người báo / thời điểm</th>
                    <th>Nguồn / vị trí</th>
                    <th>Trạng thái báo cáo</th>
                    <th>Công việc bảo trì gần nhất</th>
                    <th>Mô tả sự cố</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reports as $report)
                    <tr>
                        <td data-label="Mã báo cáo"><a class="code" href="{{ route($maintenanceRoutePrefix . 'reports.show', $report->id) }}">#{{ $report->id }}</a></td>
                        <td data-label="Thiết bị sự cố">
                            <div class="entity-stack">
                                <span>{{ $report->equipment_name }}</span>
                                <span class="meta-strip"><span class="code">{{ $report->equipment_code }}</span><span>{{ $report->quantity }} chiếc</span></span>
                            </div>
                        </td>
                        <td data-label="Người báo / thời điểm">
                            {{ $report->reporter_name }}
                            <small>{{ \App\Support\LocalTime::format($report->reported_at) }}</small>
                        </td>
                        <td data-label="Nguồn / vị trí">
                            @if($report->handover_item_id)
                                Thiết bị đang mượn
                                @if($report->request_id)
                                    <small class="meta-strip"><a href="{{ route($canManage || (int) $report->borrower_id !== (int) auth()->id() ? 'borrowing.show' : $borrowingRoutePrefix . 'show', $report->request_id) }}">Phiếu #{{ $report->request_id }}</a><span @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name }}</span></small>
                                @endif
                            @elseif($report->return_item_id)
                                Ghi nhận khi nhận trả
                                @if($report->request_id)
                                    <small class="meta-strip"><a href="{{ route($canManage || (int) $report->borrower_id !== (int) auth()->id() ? 'borrowing.show' : $borrowingRoutePrefix . 'show', $report->request_id) }}">Phiếu #{{ $report->request_id }}</a><span @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name }}</span></small>
                                @endif
                                @if($report->location_name)
                                    <small>{{ $report->room_name }} / {{ $report->location_name }}</small>
                                @endif
                            @elseif($report->location_name)
                                {{ $report->room_name }}<small>{{ $report->location_name }}</small>
                            @else
                                Không có thông tin vị trí
                            @endif
                        </td>
                        <td data-label="Trạng thái báo cáo"><span @class(['tag', 'status-tag', 'tag-pending' => in_array($report->status, ['open', 'in_progress'], true)])>{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}</span></td>
                        <td data-label="Công việc bảo trì gần nhất">
                            @if($report->maintenance_job_id)
                                @if($canManage)
                                    <span class="meta-strip"><a href="{{ route('maintenance.jobs.show', $report->maintenance_job_id) }}">#{{ $report->maintenance_job_id }}</a><span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$report->job_status] ?? $report->job_status }}</span></span>
                                @else
                                    <span class="meta-strip"><span>#{{ $report->maintenance_job_id }}</span><span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$report->job_status] ?? $report->job_status }}</span></span>
                                @endif
                                <small>Kỹ thuật viên: {{ $report->technician_name ?? 'Chưa phân công' }}</small>
                                @if($report->started_at)
                                    <small>Bắt đầu: {{ \App\Support\LocalTime::format($report->started_at) }}</small>
                                @endif
                                @if($report->accepted_at)
                                    <small>Nghiệm thu: {{ \App\Support\LocalTime::format($report->accepted_at) }}</small>
                                @endif
                            @else
                                <span class="muted">Chưa có công việc bảo trì</span>
                            @endif
                        </td>
                        <td data-label="Mô tả sự cố">{{ $report->description }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <strong>Chưa có báo cáo hỏng hoặc bảo trì phù hợp</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-summary">
        <span>
            Hiển thị {{ $reports->firstItem() ?? 0 }}–{{ $reports->lastItem() ?? 0 }}
            trong {{ $reports->total() }} báo cáo
        </span>
        {{ $reports->links() }}
    </div>
    @endif
</section>
@endsection
