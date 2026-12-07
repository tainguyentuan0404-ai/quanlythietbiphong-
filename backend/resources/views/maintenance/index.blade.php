@php
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Báo hỏng & Bảo trì')
@section('content')
<div class="heading">
    <h1>Báo hỏng &amp; Bảo trì</h1>
    <div class="heading-actions">
        @if($canManage)
            <a class="button" href="{{ route('maintenance.jobs.index') }}">@include('partials.icon', ['name' => 'wrench-adjustable'])<span>Lịch công việc bảo trì</span></a>
            <a class="button" href="{{ route('maintenance.loss-cases.index') }}">@include('partials.icon', ['name' => 'exclamation-triangle'])<span>Theo dõi thiết bị thất lạc</span></a>
        @endif
        <a class="button primary" href="{{ route($maintenanceRoutePrefix . 'reports.create') }}">@include('partials.icon', ['name' => 'exclamation-triangle'])<span>Báo hỏng thiết bị</span></a>
    </div>
</div>

<div class="summary-grid" aria-label="Thống kê báo hỏng và bảo trì">
    <div class="summary-card">
        <div class="summary-value">{{ $reportCount }}</div>
        <div class="summary-label">Tổng báo cáo sự cố</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $awaitingAcceptanceCount }}</div>
        <div class="summary-label">Công việc chưa nghiệm thu</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $acceptedThisMonthCount }}</div>
        <div class="summary-label">Công việc nghiệm thu trong tháng</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $retiredQuantity }}</div>
        <div class="summary-label">Số lượng ghi nhận thanh lý</div>
    </div>
</div>

<section class="panel">
    <div class="heading">
        <h2>Danh sách báo hỏng &amp; công việc bảo trì</h2>
        <span class="muted">{{ $jobCount }} công việc bảo trì</span>
    </div>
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
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>

    <div class="scroll">
        <table>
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
                        <td><a class="code" href="{{ route($maintenanceRoutePrefix . 'reports.show', $report->id) }}">#{{ $report->id }}</a></td>
                        <td>
                            <div class="entity-stack">
                                <span>{{ $report->equipment_name }}</span>
                                <span class="meta-strip"><span class="code">{{ $report->equipment_code }}</span><span>{{ $report->quantity }} chiếc</span></span>
                            </div>
                        </td>
                        <td>
                            {{ $report->reporter_name }}
                            <small>{{ \Illuminate\Support\Carbon::parse($report->reported_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                        </td>
                        <td>
                            @if($report->handover_item_id)
                                Dòng bàn giao #{{ $report->handover_item_id }}
                                @if($report->request_id)
                                    <small class="meta-strip"><a href="{{ route($canManage ? 'borrowing.show' : $borrowingRoutePrefix . 'show', $report->request_id) }}">Phiếu #{{ $report->request_id }}</a><span @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name }}</span></small>
                                @endif
                            @elseif($report->return_item_id)
                                Dòng trả #{{ $report->return_item_id }}
                                @if($report->request_id)
                                    <small class="meta-strip"><a href="{{ route($canManage ? 'borrowing.show' : $borrowingRoutePrefix . 'show', $report->request_id) }}">Phiếu #{{ $report->request_id }}</a><span @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name }}</span></small>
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
                        <td><span class="tag status-tag {{ in_array($report->status, ['open', 'in_progress'], true) ? 'tag-warn' : 'tag-ok' }}">{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}</span></td>
                        <td>
                            @if($report->maintenance_job_id)
                                @if($canManage)
                                    <span class="meta-strip"><a href="{{ route('maintenance.jobs.show', $report->maintenance_job_id) }}">#{{ $report->maintenance_job_id }}</a><span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$report->job_status] ?? $report->job_status }}</span></span>
                                @else
                                    <span class="meta-strip"><span>#{{ $report->maintenance_job_id }}</span><span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$report->job_status] ?? $report->job_status }}</span></span>
                                @endif
                                <small>Kỹ thuật viên: {{ $report->technician_name ?? 'Chưa phân công' }}</small>
                                @if($report->started_at)
                                    <small>Bắt đầu: {{ \Illuminate\Support\Carbon::parse($report->started_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                                @endif
                                @if($report->accepted_at)
                                    <small>Nghiệm thu: {{ \Illuminate\Support\Carbon::parse($report->accepted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                                @endif
                            @else
                                <span class="muted">Chưa có công việc bảo trì</span>
                            @endif
                        </td>
                        <td>{{ $report->description }}</td>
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
</section>
@endsection
