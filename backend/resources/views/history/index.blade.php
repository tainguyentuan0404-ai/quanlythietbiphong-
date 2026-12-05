@extends(auth()->user()->canManageEquipment() ? 'layout' : 'layouts.borrower')
@section('title', 'Lịch sử & Báo cáo')
@section('content')
<div class="heading">
    <div>
        <h1>Lịch sử &amp; Báo cáo</h1>
        <p class="muted">Lịch sử mượn trả, báo hỏng, bảo trì và hồ sơ thất lạc từ dữ liệu nghiệp vụ.</p>
    </div>
    <a class="button" href="{{ route('history.export', request()->except('page')) }}">@include('partials.icon', ['name' => 'files'])<span>Xuất CSV theo bộ lọc</span></a>
</div>

<div class="summary-grid" aria-label="Thống kê mượn trả thiết bị">
    <div class="summary-card">
        <div class="summary-value">{{ $stats['request_count'] }}</div>
        <div class="summary-label">Phiếu mượn</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $stats['currently_borrowed'] }}</div>
        <div class="summary-label">Đang mượn</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $stats['returned'] }}</div>
        <div class="summary-label">Đã trả</div>
    </div>
    <div class="summary-card warn-panel">
        <div class="summary-value">{{ $stats['overdue'] }}</div>
        <div class="summary-label">Quá hạn</div>
    </div>
</div>

<div class="summary-grid" aria-label="Thống kê hỏng và bảo trì">
    <div class="summary-card">
        <div class="summary-value">{{ $stats['damaged'] }}</div>
        <div class="summary-label">Hỏng, chưa xử lý tại kho</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $stats['maintenance'] }}</div>
        <div class="summary-label">Đang bảo trì</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $stats['repaired'] }}</div>
        <div class="summary-label">Đã sửa, nghiệm thu</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ number_format($stats['maintenance_cost'], 0, ',', '.') }} đ</div>
        <div class="summary-label">Chi phí bảo trì đã nghiệm thu</div>
    </div>
</div>
<p class="muted">Tồn hỏng và đang bảo trì là số liệu tồn kho hiện tại, áp dụng bộ lọc thiết bị. Các thống kê theo phiếu và công việc bảo trì áp dụng phạm vi tài khoản cùng bộ lọc thời gian, thiết bị và người dùng.</p>

<section class="panel">
    <form class="filters" method="get" action="{{ route('history.index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã phiếu, thiết bị, người dùng, nội dung">
        </label>
        <label>Thiết bị
            <select name="equipment_type_id">
                <option value="">Tất cả thiết bị</option>
                @foreach($equipmentTypes as $equipment)
                    <option value="{{ $equipment->id }}" @selected((string) ($filters['equipment_type_id'] ?? '') === (string) $equipment->id)>{{ $equipment->code }} · {{ $equipment->name }}</option>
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
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ [
                        'submitted' => 'Chờ duyệt',
                        'approved' => 'Đã duyệt',
                        'rejected' => 'Từ chối',
                        'cancelled' => 'Đã hủy',
                        'handed_over' => 'Đang mượn',
                        'overdue' => 'Quá hạn',
                        'requested' => 'Chờ tiếp nhận trả',
                        'confirmed' => 'Đã xác nhận trả',
                        'open' => 'Mới báo',
                        'in_progress' => 'Đang xử lý',
                        'closed' => 'Đã xử lý',
                        'scheduled' => 'Đã lập lịch',
                        'accepted' => 'Đã nghiệm thu',
                    ][$status] ?? $status }}</option>
                @endforeach
            </select>
        </label>
        <label>Từ ngày
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label>Đến ngày
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route('history.index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr>
                    <th>Thời điểm</th>
                    <th>Sự kiện</th>
                    <th>Phiếu / hồ sơ</th>
                    <th>Thiết bị</th>
                    <th>Người mượn</th>
                    <th>Người thực hiện / tiếp nhận</th>
                    <th>Trạng thái / tình trạng</th>
                    <th>Chi tiết / vị trí</th>
                </tr>
            </thead>
            <tbody>
                @forelse($events as $event)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($event->occurred_at, 'UTC')->tz($displayTimezone)->format('d/m/Y H:i') }}</td>
                        <td>{{ $event->event_label }}</td>
                        <td>
                            @if($event->request_id)
                                <a href="{{ route('borrowing.show', $event->request_id) }}">#{{ $event->request_id }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <span class="code">{{ $event->equipment_code }}</span>
                            <small>{{ $event->equipment_name }} · {{ $event->quantity }}</small>
                        </td>
                        <td @class(['borrower-name-staff' => (bool) ($event->is_staff_borrower ?? false)])>{{ $event->borrower_name ?? '—' }}</td>
                        <td>
                            {{ $event->actor_name ?? '—' }}
                            @if($event->recipient_name && $event->recipient_name !== $event->actor_name)
                                <small>Tiếp nhận: {{ $event->recipient_name }}</small>
                            @endif
                        </td>
                        <td>
                            <span class="tag status-tag">{{ $event->status_label }}</span>
                            @if($event->condition_summary)
                                <small>{{ $event->condition_summary }}</small>
                            @endif
                        </td>
                        <td>
                            {{ $event->detail ?? '—' }}
                            @if($event->location_name)
                                <small>Vị trí: {{ $event->location_name }}</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <strong>Không có lịch sử phù hợp</strong>
                                <span class="muted">Thử thay đổi từ khóa hoặc bộ lọc.</span>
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
