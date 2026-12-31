@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', $canViewAll ? 'Mượn trả thiết bị' : 'Phiếu của tôi')
@section('content')
<div class="heading">
    <h1>{{ $canViewAll ? 'Mượn trả thiết bị' : 'Phiếu của tôi' }}</h1>
    <div class="heading-actions">
        @if($canViewAll)
            <a class="button" href="{{ route('appeals.index') }}">Đơn mở tài khoản{{ $pendingAppeals > 0 ? ' ('.$pendingAppeals.')' : '' }}</a>
        @else
            <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">Báo hỏng thiết bị</a>
        @endif
        <a class="button primary" href="{{ route($borrowingRoutePrefix . 'create') }}">Tạo phiếu mượn</a>
    </div>
</div>

@if($canViewAll)
<div class="summary-strip is-seven is-odd-count" aria-label="Thống kê mượn trả">
    <div class="summary-item"><strong>{{ $pendingCount }}</strong><span>Chờ duyệt</span></div>
    <div class="summary-item"><strong>{{ $approvedCount }}</strong><span>Chờ bàn giao</span></div>
    <div class="summary-item"><strong>{{ $activeCount }}</strong><span>Đang mượn</span></div>
    <div @class(['summary-item', 'is-warn' => $debtCount > 0])><strong>{{ $debtCount }}</strong><span>Còn nợ</span></div>
    <div class="summary-item"><strong>{{ $returnedCount }}</strong><span>Đã trả</span></div>
    <div @class(['summary-item', 'is-warn' => $overdueCount > 0])><strong>{{ $overdueCount }}</strong><span>Quá hạn</span></div>
    <div class="summary-item"><strong>{{ $onTimePendingReturnCount }}</strong><span>Chờ nhận trả</span></div>
</div>
@endif

<section class="panel">
    @unless($canViewAll)
    <details class="borrowing-filter-toggle"{{ collect($filters ?? [])->filter(fn ($value) => filled($value))->isNotEmpty() ? ' open' : '' }}>
        <summary>Lọc</summary>
    @endunless
    <form class="filters" method="get" action="{{ route($borrowingRoutePrefix . 'index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã phiếu, người mượn, thiết bị">
        </label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach([
                    'submitted' => 'Chờ duyệt',
                    'approved' => 'Đã duyệt, chờ nhận',
                    'handed_over' => 'Đang mượn',
                    'debt' => 'Còn nợ',
                    'returned' => 'Đã trả',
                    'overdue' => 'Quá hạn',
                    'rejected' => 'Đã từ chối',
                    'cancelled' => 'Đã hủy',
                ] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Từ ngày gửi
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label>Đến ngày gửi
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route($borrowingRoutePrefix . 'index') }}">Đặt lại</a>
        </div>
    </form>
    @unless($canViewAll)
    </details>
    @endunless

    <div class="scroll">
        <table class="borrowing-list-table table-cards">
            <thead>
                <tr>
                    <th class="col-nowrap">Mã phiếu</th>
                    <th class="col-nowrap">Trạng thái</th>
                    @if($canViewAll)<th>Người mượn</th>@endif
                    <th>Thiết bị</th>
                    <th>Thời gian nhận</th>
                    <th>Hạn trả</th>
                    <th class="col-nowrap col-detail">Mục đích</th>
                    <th class="col-detail">Thông tin bàn giao / nhận trả</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $borrowRequest)
                    <tr>
                        <td data-label="Mã phiếu" class="col-nowrap"><a class="code" href="{{ route($borrowingRoutePrefix . 'show', $borrowRequest->id) }}">#{{ $borrowRequest->id }}</a></td>
                        <td data-label="Trạng thái" class="col-nowrap"><span @class(['tag', 'status-tag', 'tag-warn' => $borrowRequest->is_overdue || $borrowRequest->debt_overdue, 'tag-pending' => $borrowRequest->has_debt && !$borrowRequest->debt_overdue || !$borrowRequest->is_overdue && ($borrowRequest->status === 'submitted' || $borrowRequest->return_status === 'requested'), 'tag-active' => $borrowRequest->badge_tone === 'active'])>{{ $borrowRequest->status_label }}</span></td>
                        @if($canViewAll)
                            <td data-label="Người mượn" @class(['borrower-name-staff' => ($borrowRequest->borrower_role_code ?? null) === 'staff'])>{{ $borrowRequest->borrower_name }}</td>
                        @endif
                        <td data-label="Thiết bị">
                            @forelse($borrowRequest->items as $item)
                                <div class="entity-stack">
                                    <span>{{ $item->name }}</span>
                                    <span class="meta-strip"><span class="code">{{ $item->code }}</span><span>{{ $item->quantity }} chiếc</span><span class="col-detail">{{ $item->room_name }} / {{ $item->location_name }}</span></span>
                                </div>
                            @empty
                                <span class="muted">Chưa có dòng thiết bị</span>
                            @endforelse
                        </td>
                        <td data-label="Thời gian nhận">
                            Dự kiến: {{ \App\Support\LocalTime::format($borrowRequest->pickup_at) }}
                            @if($borrowRequest->handed_at)
                                <small>Đã nhận: {{ \App\Support\LocalTime::format($borrowRequest->handed_at) }}</small>
                            @endif
                        </td>
                        <td data-label="Hạn trả">
                            {{ \App\Support\LocalTime::format($borrowRequest->due_at) }}
                            @if($borrowRequest->is_overdue)
                                <small><span class="tag tag-warn">Quá hạn {{ $borrowRequest->overdue_duration }}</span></small>
                            @elseif($borrowRequest->has_debt)
                                <small>Hẹn trả nợ: {{ \Illuminate\Support\Carbon::parse($borrowRequest->debt_due_date)->format('d/m/Y') }}</small>
                            @elseif($borrowRequest->return_requested_on_time)
                                <small><span class="tag tag-pending">Đã yêu cầu đúng hạn (chờ tiếp nhận)</span></small>
                            @endif
                        </td>
                        <td data-label="Mục đích" class="col-nowrap col-detail">{{ ['teaching' => 'Dạy học', 'practice' => 'Thực hành'][$borrowRequest->purpose] ?? $borrowRequest->purpose }}</td>
                        <td data-label="Thông tin bàn giao / nhận trả" class="col-detail">
                            @if($borrowRequest->handed_at)
                                Giao: {{ $borrowRequest->handed_by_name ?? '—' }}<br>
                                <small>{{ \App\Support\LocalTime::format($borrowRequest->handed_at) }}</small>
                                @if($borrowRequest->return_status === 'confirmed')
                                    Nhận trả: {{ $borrowRequest->received_by_name ?? '—' }}
                                    <small>{{ \App\Support\LocalTime::format($borrowRequest->received_at) }}</small>
                                @elseif($borrowRequest->return_status === 'requested')
                                    <small>Chờ tiếp nhận trả thiết bị</small>
                                @endif
                            @else
                                <span class="muted">Chưa bàn giao</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canViewAll ? 8 : 7 }}">
                            <div class="empty-state">
                                <strong>Chưa có phiếu mượn phù hợp</strong>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-summary">
        <span>
            Hiển thị {{ $requests->firstItem() ?? 0 }}–{{ $requests->lastItem() ?? 0 }}
            trong {{ $requests->total() }} phiếu
        </span>
        {{ $requests->links() }}
    </div>
</section>

@if($canViewAll)
    <section id="yeu-cau-tra" class="panel">
        <div class="heading">
            <h2>Yêu cầu trả chờ tiếp nhận</h2>
            <span class="muted">{{ $pendingReturns->total() }} yêu cầu</span>
        </div>
        <div class="scroll">
            <table class="borrowing-list-table table-cards">
                <thead>
                    <tr>
                        <th>Mã phiếu</th>
                        <th>Người mượn</th>
                        <th class="col-detail">Người gửi yêu cầu</th>
                        <th>Thiết bị đã nhận</th>
                        <th>Hạn trả</th>
                        <th>Yêu cầu lúc</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingReturns as $returnRequest)
                        <tr>
                            <td data-label="Mã phiếu">
                                <a class="code" href="{{ route('borrowing.show', $returnRequest->request_id) }}">#{{ $returnRequest->request_id }}</a>
                                <small>Phiếu trả #{{ $returnRequest->id }}</small>
                            </td>
                            <td data-label="Người mượn" @class(['borrower-name-staff' => ($returnRequest->borrower_role_code ?? null) === 'staff'])>{{ $returnRequest->borrower_name }}</td>
                            <td data-label="Người gửi yêu cầu" class="col-detail">{{ $returnRequest->requester_name }}</td>
                            <td data-label="Thiết bị đã nhận">
                                @forelse($returnRequest->items as $item)
                                    <div class="entity-stack">
                                        <span>{{ $item->equipment_name }}</span>
                                        <span class="meta-strip"><span>{{ $item->quantity }} chiếc</span><span class="col-detail">{{ $item->location_name }}</span></span>
                                    </div>
                                @empty
                                    <span class="muted">Không có chi tiết thiết bị</span>
                                @endforelse
                            </td>
                            <td data-label="Hạn trả">{{ \App\Support\LocalTime::format($returnRequest->due_at) }}</td>
                            <td data-label="Yêu cầu lúc">{{ \App\Support\LocalTime::format($returnRequest->requested_at) }}</td>
                            <td><a class="button" href="{{ route('borrowing.return.receive.create', $returnRequest->request_id) }}">Tiếp nhận trả</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><span class="muted">Không có yêu cầu trả nào đang chờ tiếp nhận.</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="pagination-summary">
            <span>
                Hiển thị {{ $pendingReturns->firstItem() ?? 0 }}–{{ $pendingReturns->lastItem() ?? 0 }}
                trong {{ $pendingReturns->total() }} yêu cầu
            </span>
            {{ $pendingReturns->links() }}
        </div>
    </section>
@endif
@endsection
