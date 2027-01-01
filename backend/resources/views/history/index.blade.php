@extends(auth()->user()->canManageEquipment() ? 'layout' : 'layouts.borrower')
@section('title', 'Lịch sử & Báo cáo')
@section('content')
<div class="heading">
    <h1>Lịch sử &amp; Báo cáo</h1>
    <a class="button" href="{{ route('history.export', request()->except('page')) }}">@include('partials.icon', ['name' => 'files'])<span>Xuất CSV theo bộ lọc</span></a>
</div>

<div class="summary-strip" style="--kpi-cols: 4" aria-label="Thống kê lịch sử">
    <div class="summary-item"><strong>{{ $stats['request_count'] }}</strong><span>Phiếu mượn</span></div>
    <div class="summary-item"><strong>{{ $stats['currently_borrowed'] }}</strong><span>Đang mượn</span></div>
    <div class="summary-item"><strong>{{ $stats['returned'] }}</strong><span>Đã trả</span></div>
    <div @class(['summary-item', 'is-warn' => $stats['overdue'] > 0])><strong>{{ $stats['overdue'] }}</strong><span>Quá hạn</span></div>
    <div class="summary-item"><strong>{{ $stats['damaged'] }}</strong><span>Đang hỏng</span></div>
    <div class="summary-item"><strong>{{ $stats['maintenance'] }}</strong><span>Đang bảo trì</span></div>
    <div class="summary-item"><strong>{{ $stats['repaired'] }}</strong><span>Đã sửa</span></div>
    <div class="summary-item"><strong>{{ number_format($stats['maintenance_cost'], 0, ',', '.') }} đ</strong><span>Chi phí sửa</span></div>
</div>
@if($stats['discrepancy'] !== null)
<p class="metric-inline"><span class="metric-pair">Mục bị lệch khi kiểm kê: <strong>{{ $stats['discrepancy'] }}</strong></span></p>
@endif

<section class="panel">
    <form class="filters filters-grid" method="get" action="{{ route('history.index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Từ khóa">
        </label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $statusLabels[$status] ?? $status }}</option>
                @endforeach
            </select>
        </label>
        <label>Từ ngày
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label>Đến ngày
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <details class="borrowing-filter-toggle filter-more"{{ filled($filters['equipment_type_id'] ?? null) || filled($filters['user_id'] ?? null) ? ' open' : '' }}>
            <summary>Lọc thêm</summary>
            <div class="filter-more-fields">
                <label>Thiết bị
                    <select name="equipment_type_id">
                        <option value="">Tất cả thiết bị</option>
                        @foreach($equipmentTypes as $equipment)
                            <option value="{{ $equipment->id }}" @selected((string) ($filters['equipment_type_id'] ?? '') === (string) $equipment->id)>{{ $equipment->code }} - {{ $equipment->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Người dùng
                    <select name="user_id">
                        <option value="">Tất cả người dùng</option>
                        @foreach($users as $person)
                            <option value="{{ $person->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $person->id)>{{ $person->full_name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </details>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route('history.index') }}">Đặt lại</a>
        </div>
    </form>

    <div class="scroll">
        <table class="history-list-table table-cards">
            <thead>
                <tr>
                    <th>Thời điểm &amp; Sự kiện</th>
                    <th>Thiết bị</th>
                    <th>Người liên quan</th>
                    <th>Trạng thái</th>
                    <th>Chi tiết / vị trí</th>
                </tr>
            </thead>
            <tbody>
                @forelse($events as $event)
                    <tr>
                        <td data-label="Thời điểm &amp; Sự kiện">
                            <div class="entity-stack">
                                <strong>{{ $event->event_label }}</strong>
                                <span class="meta-strip">@if($event->request_id)<a href="{{ route('borrowing.show', $event->request_id) }}">#{{ $event->request_id }}</a>@endif<span>{{ \App\Support\LocalTime::format($event->occurred_at) }}</span></span>
                            </div>
                        </td>
                        <td data-label="Thiết bị">
                            <div class="entity-stack">
                                <span>{{ $event->equipment_name }}</span>
                                <span class="meta-strip"><span class="code">{{ $event->equipment_code }}</span>@if($event->quantity !== null)<span>Số lượng: {{ $event->quantity }}</span>@endif</span>
                            </div>
                        </td>
                        <td data-label="Người liên quan">
                            <div class="entity-stack">
                                <span @class(['borrower-name-staff' => (bool) ($event->is_staff_borrower ?? false)])>{{ $event->borrower_name ?? '—' }}</span>
                                @if($event->actor_name)
                                    <small>Thực hiện: {{ $event->actor_name }}</small>
                                @endif
                                @if($event->recipient_name && $event->recipient_name !== $event->actor_name)
                                    <small>Tiếp nhận: {{ $event->recipient_name }}</small>
                                @endif
                            </div>
                        </td>
                        <td data-label="Trạng thái">
                            <span @class(['tag', 'status-tag', 'tag-warn' => $event->status === 'overdue', 'tag-pending' => in_array($event->status, ['submitted', 'requested', 'open', 'in_progress', 'loss_open', 'repairing'], true)])>{{ $event->status_label }}</span>
                            @if($event->condition_items !== [])
                                <span class="metric-inline">@foreach($event->condition_items as [$label, $value])<span class="metric-pair">{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</span>
                            @elseif($event->condition_summary)
                                <small>{{ $event->condition_summary }}</small>
                            @endif
                        </td>
                        <td data-label="Chi tiết / vị trí">
                            @if($event->detail_items !== [])
                                <span class="metric-inline">@foreach($event->detail_items as [$label, $value])<span class="metric-pair">{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</span>
                            @else
                                {{ $event->detail ?? '—' }}
                            @endif
                            @if($event->location_name)
                                <small>Vị trí: {{ $event->location_name }}</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <strong>Không có lịch sử phù hợp</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-summary">
        <span>Hiển thị {{ $events->firstItem() ?? 0 }}–{{ $events->lastItem() ?? 0 }} trong {{ $events->total() }} sự kiện</span>
        {{ $events->links() }}
    </div>
</section>
@endsection
