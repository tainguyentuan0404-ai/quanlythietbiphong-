@extends('layout')
@section('title', 'Lịch công việc bảo trì')
@section('content')
<div class="heading">
    <div>
        <h1>Lịch công việc bảo trì</h1>
        <p class="muted">Theo dõi công việc đã lập lịch và số lượng thiết bị đang được bảo trì.</p>
    </div>
    <a class="button" href="{{ route('maintenance.index') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại báo cáo hư hỏng</span></a>
</div>

<div class="summary-grid" aria-label="Thống kê công việc bảo trì">
    <div class="summary-card">
        <div class="summary-value">{{ $scheduledCount }}</div>
        <div class="summary-label">Đã lập lịch</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $inProgressCount }}</div>
        <div class="summary-label">Đang bảo trì</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $completedCount }}</div>
        <div class="summary-label">Đã nghiệm thu</div>
    </div>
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
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route('maintenance.jobs.index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>

    <div class="scroll">
        <table>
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
                        <td><a class="code" href="{{ route('maintenance.jobs.show', $job->id) }}">#{{ $job->id }}</a></td>
                        <td>
                            <a href="{{ route('maintenance.reports.show', $job->damage_report_id) }}">Báo cáo #{{ $job->damage_report_id }}</a>
                            <small><span class="code">{{ $job->equipment_code }}</span> · {{ $job->equipment_name }}</small>
                            <small>{{ $job->report_description }}</small>
                        </td>
                        <td class="num">{{ $job->quantity }} / {{ $job->report_quantity }}</td>
                        <td>{{ $job->technician_name ?? 'Chưa phân công' }}</td>
                        <td>{{ $job->planned_at ? \Illuminate\Support\Carbon::parse($job->planned_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : 'Chưa đặt lịch' }}</td>
                        <td>
                            <small>Đã phân loại: {{ $job->repaired_quantity + $job->damaged_quantity + $job->retired_quantity }} / {{ $job->quantity }}</small>
                            @if($job->started_at)
                                <small>Bắt đầu: {{ \Illuminate\Support\Carbon::parse($job->started_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                            @if($job->accepted_at)
                                <small>Nghiệm thu: {{ \Illuminate\Support\Carbon::parse($job->accepted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                        </td>
                        <td>
                            @if($job->room_name || $job->location_name)
                                {{ $job->room_name ?? '—' }} / {{ $job->location_name ?? '—' }}
                                <small>{{ $job->status === 'in_progress' ? 'Đang ở nhóm maintenance' : 'Chưa chuyển tồn kho khi mới lập lịch' }}</small>
                            @else
                                <span class="muted">Chờ thiết bị được trả về</span>
                            @endif
                        </td>
                        <td><span class="tag status-tag">{{ ['scheduled' => 'Đã lập lịch', 'in_progress' => 'Đang bảo trì', 'accepted' => 'Đã nghiệm thu'][$job->status] ?? $job->status }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <strong>Chưa có công việc bảo trì</strong>
                                <span class="muted">Công việc sẽ xuất hiện sau khi nhân viên tiếp nhận báo cáo và lập lịch.</span>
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
