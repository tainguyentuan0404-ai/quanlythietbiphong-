@extends('layout')
@section('title', 'Chi tiết phiếu mượn')
@section('content')
<div class="heading">
    <div>
        <h1>Chi tiết phiếu mượn #{{ $borrowRequest->id }}</h1>
        <span class="tag status-tag {{ $borrowRequest->is_overdue ? 'tag-warn' : '' }}">{{ $borrowRequest->status_label }}</span>
    </div>
    <a class="button" href="{{ route('borrowing.index') }}">Quay lại danh sách</a>
</div>
@if($borrowRequest->is_overdue)
    <p class="hint"><span class="tag tag-warn">Đã quá hạn {{ $borrowRequest->overdue_duration }}</span> · Chưa có xác nhận trả.</p>
@elseif($borrowRequest->return_requested_on_time)
    <p class="hint"><span class="tag tag-ok">Yêu cầu trả đã gửi đúng hạn</span> · Đang chờ nhân viên tiếp nhận; chưa tính quá hạn.</p>
@endif

@if($canReview || $canCancel || $canHandover || $canRequestReturn || $canConfirmReturn)
    <section class="panel">
        <h2>Thao tác phiếu</h2>
        <div class="filters">
            @if($canRequestReturn)
                <a class="button primary" href="{{ route('borrowing.return.create', $borrowRequest->id) }}">Yêu cầu trả thiết bị</a>
            @endif
            @if($canConfirmReturn)
                <a class="button primary" href="{{ route('borrowing.return.receive.create', $borrowRequest->id) }}">Tiếp nhận và xác nhận trả</a>
            @endif
            @if($canHandover)
                <a class="button primary" href="{{ route('borrowing.handover.create', $borrowRequest->id) }}">Xác nhận bàn giao</a>
            @endif
            @if($canReview)
                <form method="post" action="{{ route('borrowing.approve', $borrowRequest->id) }}" onsubmit="return confirm('Bạn có chắc muốn duyệt phiếu này?')">
                    @csrf
                    <button class="primary" type="submit">Duyệt phiếu</button>
                </form>
                <form method="post" action="{{ route('borrowing.reject', $borrowRequest->id) }}" onsubmit="return confirm('Bạn có chắc muốn từ chối phiếu này?')">
                    @csrf
                    <label for="rejection_reason">Lý do từ chối
                        <textarea id="rejection_reason" name="rejection_reason" required>{{ old('rejection_reason') }}</textarea>
                    </label>
                    <button type="submit">Từ chối phiếu</button>
                </form>
            @endif
            @if($canCancel)
                <form method="post" action="{{ route('borrowing.cancel', $borrowRequest->id) }}" onsubmit="return confirm('Bạn có chắc muốn hủy phiếu này?')">
                    @csrf
                    <button type="submit">Hủy phiếu</button>
                </form>
            @endif
        </div>
    </section>
@endif

<section class="panel">
    <h2>Thông tin phiếu mượn</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Mã phiếu</span><strong>#{{ $borrowRequest->id }}</strong></div>
        <div><span class="detail-label">Ngày đăng ký</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->submitted_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        <div><span class="detail-label">Thời gian nhận dự kiến</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->pickup_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        <div><span class="detail-label">Hạn trả</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        <div><span class="detail-label">Mục đích sử dụng</span><strong>{{ ['teaching' => 'Dạy học', 'practice' => 'Thực hành'][$borrowRequest->purpose] ?? $borrowRequest->purpose }}</strong></div>
        <div><span class="detail-label">Xác nhận mục đích lúc</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->purpose_confirmed_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
    </div>
</section>

<section class="panel">
    <h2>Người mượn</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Họ tên</span><strong>{{ $borrowRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Tài khoản</span><strong>{{ $borrowRequest->borrower_login }}</strong></div>
    </div>
</section>

<section class="panel">
    <h2>Xét duyệt</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Người xét duyệt</span><strong>{{ $borrowRequest->reviewer_name ?? 'Chưa xét duyệt' }}</strong></div>
        <div><span class="detail-label">Thời gian xét duyệt</span>
            <strong>
                @if($borrowRequest->reviewed_at)
                    {{ \Illuminate\Support\Carbon::parse($borrowRequest->reviewed_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                @else
                    —
                @endif
            </strong>
        </div>
    </div>
    @if($borrowRequest->rejection_reason)
        <p class="detail-reason"><strong>Lý do từ chối:</strong> {{ $borrowRequest->rejection_reason }}</p>
    @endif
</section>

<section class="panel">
    <h2>Thiết bị đăng ký mượn</h2>
    <div class="scroll">
        <table>
            <thead>
                <tr><th>Mã thiết bị</th><th>Tên thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng</th></tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td class="code">{{ $item->code }}</td>
                        <td>{{ $item->equipment_name }}</td>
                        <td>{{ $item->room_name }} / {{ $item->location_name }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4"><span class="muted">Phiếu chưa có dòng thiết bị.</span></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if($borrowRequest->handover_id)
    <section class="panel">
        <h2>Bàn giao thiết bị</h2>
        <div class="detail-grid">
            <div><span class="detail-label">Trạng thái bàn giao</span><strong>{{ $borrowRequest->handover_status === 'handed_over' ? 'Đã bàn giao' : $borrowRequest->handover_status }}</strong></div>
            <div><span class="detail-label">Thời gian bàn giao</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->handed_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
            <div><span class="detail-label">Người giao</span><strong>{{ $borrowRequest->handed_by_name ?? '—' }}</strong></div>
            <div><span class="detail-label">Người nhận</span><strong>{{ $borrowRequest->handover_received_by_name ?? '—' }}</strong></div>
        </div>
        <div class="scroll">
            <table>
                <thead>
                    <tr><th>Thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng giao</th><th>Tình trạng lúc giao</th></tr>
                </thead>
                <tbody>
                    @forelse($handoverItems as $item)
                        <tr>
                            <td><span class="code">{{ $item->code }}</span> · {{ $item->equipment_name }}</td>
                            <td>{{ $item->room_name }} / {{ $item->location_name }}</td>
                            <td class="num">{{ $item->quantity }}</td>
                            <td>{{ $item->condition_at_handover }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><span class="muted">Chưa có chi tiết bàn giao.</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endif

@if($borrowRequest->return_record_id)
    <section class="panel">
        <h2>Trả thiết bị</h2>
        <div class="detail-grid">
            <div><span class="detail-label">Trạng thái trả</span><strong>{{ $borrowRequest->return_status === 'confirmed' ? 'Đã xác nhận trả' : 'Chờ tiếp nhận trả thiết bị' }}</strong></div>
            <div><span class="detail-label">Người yêu cầu trả</span><strong>{{ $borrowRequest->return_requested_by_name ?? '—' }}</strong></div>
            <div><span class="detail-label">Thời gian yêu cầu</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->return_requested_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
            <div><span class="detail-label">Người nhận trả</span><strong>{{ $borrowRequest->return_received_by_name ?? 'Chưa xác nhận' }}</strong></div>
            <div><span class="detail-label">Thời gian nhận trả</span>
                <strong>
                    @if($borrowRequest->return_received_at)
                        {{ \Illuminate\Support\Carbon::parse($borrowRequest->return_received_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                    @else
                        —
                    @endif
                </strong>
            </div>
        </div>
        <div class="scroll">
            <table>
                <thead>
                    <tr><th>Thiết bị</th><th class="num">Tốt</th><th class="num">Hỏng</th><th class="num">Thiếu</th><th>Vị trí nhập lại</th><th>Báo hỏng</th><th>Hồ sơ thất lạc</th></tr>
                </thead>
                <tbody>
                    @forelse($returnItems as $item)
                        <tr>
                            <td><span class="code">{{ $item->code }}</span> · {{ $item->equipment_name }}</td>
                            <td class="num">{{ $item->good_quantity }}</td>
                            <td class="num">{{ $item->damaged_quantity }}</td>
                            <td class="num">{{ $item->missing_quantity }}</td>
                            <td>
                                @if($item->destination_location_name)
                                    {{ $item->destination_room_name }} / {{ $item->destination_location_name }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @forelse($item->damage_reports as $report)
                                    <strong>#{{ $report->id }} · {{ $report->quantity }} chiếc · {{ $report->status }}</strong>
                                    <small>Người báo: {{ $report->reporter_name }} · {{ \Illuminate\Support\Carbon::parse($report->reported_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</small>
                                    <small>{{ $report->description }}</small>
                                @empty
                                    <span class="muted">{{ (int) $item->damaged_quantity > 0 ? 'Chưa có báo cáo hỏng' : '—' }}</span>
                                @endforelse
                            </td>
                            <td>
                                @if($item->loss_case_id)
                                    @if($canViewLossCases)
                                        <a href="{{ route('maintenance.loss-cases.show', $item->loss_case_id) }}">Hồ sơ #{{ $item->loss_case_id }}</a>
                                    @else
                                        Hồ sơ #{{ $item->loss_case_id }}
                                    @endif
                                    <small>Trạng thái: {{ $item->loss_status }}</small>
                                    <small>Thu hồi {{ $item->loss_recovered_quantity }} / {{ $item->loss_quantity }} · Ghi giảm {{ $item->loss_written_off_quantity }} · Còn {{ $item->loss_quantity - $item->loss_recovered_quantity - $item->loss_written_off_quantity }}</small>
                                @else
                                    <span class="muted">{{ (int) $item->missing_quantity > 0 ? 'Chưa có hồ sơ thất lạc' : '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><span class="muted">{{ $borrowRequest->return_status === 'requested' ? 'Đang chờ nhân viên kiểm tra và ghi nhận kết quả trả.' : 'Chưa có chi tiết thiết bị trả.' }}</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endif

<section class="panel">
    <h2>Lịch sử xử lý</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="muted">
                    {{ $activity->actor_name ?? 'Hệ thống' }} ·
                    {{ \Illuminate\Support\Carbon::parse($activity->happened_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}
                </span>
            </div>
            @if($activity->details)
                <ul class="activity-details">
                    @foreach($activity->details as $key => $value)
                        <li>
                            {{ str_replace('_', ' ', (string) $key) }}:
                            {{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_bool($value) ? ($value ? 'Có' : 'Không') : ($value ?? '—')) }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có lịch sử xử lý được ghi nhận.</p>
    @endforelse
</section>
@endsection
