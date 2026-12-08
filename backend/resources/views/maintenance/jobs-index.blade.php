@extends('layout')
@section('title', 'Lịch công việc bảo trì')
@section('content')
<div class="heading">
    <h1>Lịch công việc bảo trì</h1>
    <a class="button" href="{{ route('maintenance.index') }}">Quay lại báo cáo hư hỏng</a>
</div>

<div class="summary-strip is-odd-count" style="--kpi-cols: 3" aria-label="Thống kê công việc bảo trì">
    <div class="summary-item"><strong>{{ $scheduledCount }}</strong><span>Đã lập lịch</span></div>
    <div class="summary-item"><strong>{{ $inProgressCount }}</strong><span>Đang bảo trì</span></div>
    <div class="summary-item"><strong>{{ $completedCount }}</strong><span>Đã nghiệm thu</span></div>
</div>

<section class="panel">
    <form class="filters" method="get" action="{{ route('maintenance.jobs.index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã công việc, báo cáo, thiết bị, kỹ thuật viên">
        </label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$status] ?? $status }}</option>
                @endforeach
            </select>
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route('maintenance.jobs.index') }}">Đặt lại</a>
        </div>
    </form>

    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr>
                    <th>Công việc</th>
                    <th>Báo cáo / thiết bị</th>
                    <th>Số lượng</th>
                    <th>Kỹ thuật viên</th>
                    <th>Dự kiến</th>
                    <th>Tiến độ / thực hiện</th>
                    <th>Vị trí / tồn kho</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @forelse($jobs as $job)
                    <tr>
                        <td data-label="Công việc"><a class="code" href="{{ route('maintenance.jobs.show', $job->id) }}">#{{ $job->id }}</a></td>
                        <td data-label="Báo cáo / thiết bị">
                            <a href="{{ route('maintenance.reports.show', $job->damage_report_id) }}">Báo cáo #{{ $job->damage_report_id }}</a>
                            <small class="meta-strip"><span class="code">{{ $job->equipment_code }}</span><span>{{ $job->equipment_name }}</span></small>
                            <small>{{ $job->report_description }}</small>
                        </td>
                        <td data-label="Số lượng" class="num">{{ $job->quantity }} / {{ $job->report_quantity }}</td>
                        <td data-label="Kỹ thuật viên">{{ $job->technician_name ?? 'Chưa phân công' }}</td>
                        <td data-label="Dự kiến">{{ $job->planned_at ? \Illuminate\Support\Carbon::parse($job->planned_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : 'Chưa đặt lịch' }}</td>
                        <td data-label="Tiến độ / thực hiện">
                            <small>Đã phân loại: {{ $job->repaired_quantity + $job->damaged_quantity + $job->retired_quantity }} / {{ $job->quantity }}</small>
                            @if($job->started_at)
                                <small>Bắt đầu: {{ \Illuminate\Support\Carbon::parse($job->started_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                            @if($job->accepted_at)
                                <small>Nghiệm thu: {{ \Illuminate\Support\Carbon::parse($job->accepted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                        </td>
                        <td data-label="Vị trí / tồn kho">
                            @if($job->room_name || $job->location_name)
                                {{ $job->room_name ?? '—' }} / {{ $job->location_name ?? '—' }}
                            @else
                                <span class="muted">Chờ thiết bị được trả về</span>
                            @endif
                        </td>
                        <td data-label="Trạng thái"><span @class(['tag', 'status-tag', 'tag-pending' => $job->status === 'in_progress'])>{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$job->status] ?? $job->status }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <strong>Chưa có công việc bảo trì</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-summary">
        <span>Hiển thị {{ $jobs->firstItem() ?? 0 }}–{{ $jobs->lastItem() ?? 0 }} trong {{ $jobs->total() }} công việc</span>
        {{ $jobs->links() }}
    </div>
</section>
@endsection
