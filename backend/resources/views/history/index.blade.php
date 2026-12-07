@extends(auth()->user()->canManageEquipment() ? 'layout' : 'layouts.borrower')
@section('title', 'Lịch sử & Báo cáo')
@section('content')
<div class="heading">
    <h1>Lịch sử &amp; Báo cáo</h1>
    <a class="button" href="{{ route('history.export', request()->except('page')) }}">@include('partials.icon', ['name' => 'files'])<span>Xuất CSV theo bộ lọc</span></a>
</div>

<div class="summary-groups">
    <section class="summary-group" aria-labelledby="history-summary-borrow">
        <h2 id="history-summary-borrow">Mượn trả</h2>
        <dl>
            <div><dt>Phiếu mượn</dt><dd>{{ $stats['request_count'] }}</dd></div>
            <div><dt>Đang mượn</dt><dd>{{ $stats['currently_borrowed'] }}</dd></div>
            <div><dt>Đã trả</dt><dd>{{ $stats['returned'] }}</dd></div>
            <div @class(['is-warn' => $stats['overdue'] > 0])><dt>Quá hạn</dt><dd>{{ $stats['overdue'] }}</dd></div>
        </dl>
    </section>
    <section class="summary-group" aria-labelledby="history-summary-maintenance">
        <h2 id="history-summary-maintenance">Hỏng &amp; Bảo trì</h2>
        <dl>
            <div><dt>Tồn hỏng hiện tại</dt><dd>{{ $stats['damaged'] }}</dd></div>
            <div><dt>Đang bảo trì hiện tại</dt><dd>{{ $stats['maintenance'] }}</dd></div>
            <div><dt>Đã sửa, nghiệm thu</dt><dd>{{ $stats['repaired'] }}</dd></div>
            <div><dt>Chi phí đã nghiệm thu</dt><dd>{{ number_format($stats['maintenance_cost'], 0, ',', '.') }} đ</dd></div>
        </dl>
    </section>
</div>

<section class="panel">
    <form class="filters" method="get" action="{{ route('history.index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã phiếu, thiết bị, người dùng, nội dung">
        </label>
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
                        'open' => 'Chờ tiếp nhận',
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
        <table class="history-list-table">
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
                        <td>
                            <div class="entity-stack">
                                <strong>{{ $event->event_label }}</strong>
                                <span class="meta-strip">@if($event->request_id)<a href="{{ route('borrowing.show', $event->request_id) }}">#{{ $event->request_id }}</a>@endif<span>{{ \Illuminate\Support\Carbon::parse($event->occurred_at, 'UTC')->tz($displayTimezone)->format('d/m/Y H:i') }}</span></span>
                            </div>
                        </td>
                        <td>
                            <div class="entity-stack">
                                <span>{{ $event->equipment_name }}</span>
                                <span class="meta-strip"><span class="code">{{ $event->equipment_code }}</span>@if($event->quantity !== null)<span>Số lượng: {{ $event->quantity }}</span>@endif</span>
                            </div>
                        </td>
                        <td>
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
                        <td>
                            <span class="tag status-tag">{{ $event->status_label }}</span>
                            @if($event->condition_items !== [])
                                <span class="metric-inline">@foreach($event->condition_items as [$label, $value])<span class="metric-pair">{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</span>
                            @elseif($event->condition_summary)
                                <small>{{ $event->condition_summary }}</small>
                            @endif
                        </td>
                        <td>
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
