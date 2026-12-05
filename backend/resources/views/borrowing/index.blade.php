@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', $canViewAll ? 'Mượn trả thiết bị' : 'Phiếu của tôi')
@section('content')
<div class="heading">
    <div>
        <h1>{{ $canViewAll ? 'Mượn trả thiết bị' : 'Phiếu của tôi' }}</h1>
        <p class="muted">{{ $canViewAll ? 'Theo dõi yêu cầu mượn, thời hạn trả và thông tin bàn giao từ dữ liệu hệ thống.' : 'Theo dõi các phiếu mượn, thời hạn trả và yêu cầu trả thiết bị của tài khoản bạn.' }}</p>
    </div>
    <div class="filters">
        @unless($canViewAll)
            <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'exclamation-triangle'])<span>Báo hỏng thiết bị</span></a>
        @endunless
        <a class="button primary" href="{{ route($borrowingRoutePrefix . 'create') }}">@include('partials.icon', ['name' => 'journal-plus'])<span>Đăng ký mượn mới</span></a>
    </div>
</div>

<div class="summary-grid summary-grid-borrowing" aria-label="Thống kê mượn trả">
    <div class="summary-card">
        <div class="summary-value">{{ $pendingCount }}</div>
        <div class="summary-label">Chờ xét duyệt</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $approvedCount }}</div>
        <div class="summary-label">Đã duyệt, chờ nhận</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $activeCount }}</div>
        <div class="summary-label">Đang mượn</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $returnedCount }}</div>
        <div class="summary-label">Đã trả (đã xác nhận)</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $overdueCount }}</div>
        <div class="summary-label">Quá hạn, chưa xác nhận trả</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $onTimePendingReturnCount }}</div>
        <div class="summary-label">Đã yêu cầu trả đúng hạn, chờ tiếp nhận</div>
    </div>
</div>

<section class="panel">
    <div class="heading">
        <h2>Danh sách phiếu mượn thiết bị</h2>
        @unless($canViewAll)<span class="muted">Chỉ hiển thị yêu cầu của tài khoản bạn.</span>@endunless
    </div>
    <form class="filters" method="get" action="{{ route($borrowingRoutePrefix . 'index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã phiếu, người mượn, thiết bị">
        </label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach([
                    'submitted' => 'Chờ xét duyệt',
                    'approved' => 'Đã duyệt, chờ nhận',
                    'handed_over' => 'Đang mượn',
                    'returned' => 'Đã hoàn trả',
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
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route($borrowingRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr>
                    <th>Mã phiếu</th>
                    @if($canViewAll)<th>Người mượn</th>@endif
                    <th>Thiết bị</th>
                    <th>Thời gian nhận</th>
                    <th>Hạn trả</th>
                    <th>Mục đích</th>
                    <th>Trạng thái</th>
                    <th>Thông tin bàn giao / nhận trả</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $borrowRequest)
                    <tr>
                        <td><a class="code" href="{{ route($borrowingRoutePrefix . 'show', $borrowRequest->id) }}">#{{ $borrowRequest->id }}</a></td>
                        @if($canViewAll)
                            <td @class(['borrower-name-staff' => ($borrowRequest->borrower_role_code ?? null) === 'staff'])>{{ $borrowRequest->borrower_name }}</td>
                        @endif
                        <td>
                            @forelse($borrowRequest->items as $item)
                                <span class="code">{{ $item->code }}</span> · {{ $item->name }}
                                <small>{{ $item->quantity }} chiếc · {{ $item->room_name }} / {{ $item->location_name }}</small>
                            @empty
                                <span class="muted">Chưa có dòng thiết bị</span>
                            @endforelse
                        </td>
                        <td>
                            Dự kiến: {{ \Illuminate\Support\Carbon::parse($borrowRequest->pickup_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            @if($borrowRequest->handed_at)
                                <small>Đã nhận: {{ \Illuminate\Support\Carbon::parse($borrowRequest->handed_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                            @endif
                        </td>
                        <td>
                            {{ \Illuminate\Support\Carbon::parse($borrowRequest->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                            @if($borrowRequest->is_overdue)
                                <small><span class="tag tag-warn">Quá hạn {{ $borrowRequest->overdue_duration }}</span></small>
                            @elseif($borrowRequest->return_requested_on_time)
                                <small><span class="tag tag-ok">Đã yêu cầu đúng hạn · chờ tiếp nhận</span></small>
                            @endif
                        </td>
                        <td>{{ ['teaching' => 'Dạy học', 'practice' => 'Thực hành'][$borrowRequest->purpose] ?? $borrowRequest->purpose }}</td>
                        <td><span class="tag status-tag {{ $borrowRequest->is_overdue ? 'tag-warn' : '' }}">{{ $borrowRequest->status_label }}</span></td>
                        <td>
                            @if($borrowRequest->handed_at)
                                Giao: {{ $borrowRequest->handed_by_name ?? '—' }}<br>
                                <small>{{ \Illuminate\Support\Carbon::parse($borrowRequest->handed_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                                @if($borrowRequest->return_status === 'confirmed')
                                    Nhận trả: {{ $borrowRequest->received_by_name ?? '—' }}
                                    <small>{{ \Illuminate\Support\Carbon::parse($borrowRequest->received_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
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
                                <span class="muted">Danh sách sẽ hiển thị dữ liệu khi có yêu cầu mượn trong hệ thống.</span>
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
            <table>
                <thead>
                    <tr>
                        <th>Mã phiếu</th>
                        <th>Người mượn</th>
                        <th>Người gửi yêu cầu</th>
                        <th>Thiết bị đã nhận</th>
                        <th>Hạn trả</th>
                        <th>Yêu cầu lúc</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingReturns as $returnRequest)
                        <tr>
                            <td>
                                <a class="code" href="{{ route('borrowing.show', $returnRequest->request_id) }}">#{{ $returnRequest->request_id }}</a>
                                <small>Phiếu trả #{{ $returnRequest->id }}</small>
                                <a class="button" href="{{ route('borrowing.return.receive.create', $returnRequest->request_id) }}">@include('partials.icon', ['name' => 'check2-all'])<span>Tiếp nhận trả</span></a>
                            </td>
                            <td @class(['borrower-name-staff' => ($returnRequest->borrower_role_code ?? null) === 'staff'])>{{ $returnRequest->borrower_name }}</td>
                            <td>{{ $returnRequest->requester_name }}</td>
                            <td>
                                @forelse($returnRequest->items as $item)
                                    {{ $item->equipment_name }} · {{ $item->quantity }} chiếc
                                    <small>{{ $item->location_name }}</small>
                                @empty
                                    <span class="muted">Không có chi tiết thiết bị</span>
                                @endforelse
                            </td>
                            <td>{{ \Illuminate\Support\Carbon::parse($returnRequest->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($returnRequest->requested_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><span class="muted">Không có yêu cầu trả nào đang chờ tiếp nhận.</span></td></tr>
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
