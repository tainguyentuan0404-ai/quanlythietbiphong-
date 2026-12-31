@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Chi tiết phiếu mượn')
@section('content')
@include('partials.print-header', ['title' => 'PHIẾU MƯỢN TRẢ THIẾT BỊ', 'code' => 'Phiếu #' . $borrowRequest->id])
<div class="heading">
    <div class="heading-title">
        <h1>Chi tiết phiếu mượn #{{ $borrowRequest->id }}</h1>
        <span @class(['tag', 'status-tag', 'tag-warn' => $borrowRequest->is_overdue || $borrowRequest->debt_overdue, 'tag-pending' => $borrowRequest->has_debt && !$borrowRequest->debt_overdue || !$borrowRequest->is_overdue && ($borrowRequest->status === 'submitted' || $borrowRequest->return_requested_on_time), 'tag-active' => $borrowRequest->badge_tone === 'active'])>{{ $borrowRequest->status_label }}</span>
    </div>
    <div class="heading-actions request-heading-actions no-print">
        @if($canEditRequest)
            <a class="button" href="{{ route($borrowingRoutePrefix . 'edit', $borrowRequest->id) }}">Sửa phiếu</a>
        @endif
        @if($canRepeatRequest)
            <a class="button" href="{{ route($borrowingRoutePrefix . 'create', ['from_request_id' => $borrowRequest->id]) }}">Mượn lại từ phiếu này</a>
        @endif
        <button type="button" data-print-report>@include('partials.icon', ['name' => 'printer'])<span>In phiếu</span></button>
        <a class="button" href="{{ route($borrowingRoutePrefix . 'index') }}">Quay lại danh sách</a>
    </div>
</div>
@if($borrowRequest->is_overdue)
    <p class="meta-strip request-status-note"><span class="tag tag-warn">Đã quá hạn {{ $borrowRequest->overdue_duration }}</span><span>Chưa có xác nhận trả.</span></p>
@elseif($borrowRequest->return_requested_on_time)
    <p class="meta-strip request-status-note"><span class="tag tag-pending">Yêu cầu trả đã gửi đúng hạn</span><span>Đang chờ nhân viên tiếp nhận, chưa tính quá hạn.</span></p>
@endif

@php
    $canReportBorrowingDamage = $damageItems->isNotEmpty();
    $rejectPanelOpen = $errors->has('rejection_reason') || old('rejection_reason') !== null;
    $damagePanelOpen = old('source') !== null || $errors->hasAny(['source', 'quantity', 'description', 'submission_token']);
@endphp
@if($canReview || $canCancel || $canHandover || $canRequestReturn || $canConfirmReturn || $canReportBorrowingDamage)
    <section class="panel no-print">
        <h2>Thao tác phiếu</h2>
        <div class="request-action-bar">
            @if($canRequestReturn || $canReportBorrowingDamage || $canConfirmReturn || $canHandover || $canReview)
                <div class="request-action-primary">
                    @if($canRequestReturn && $canViewLossCases)
                        <form class="inline-action-form" method="post" action="{{ route('borrowing.return.store', $borrowRequest->id) }}">
                            @csrf
                            <input type="hidden" name="then" value="receive">
                            <button class="primary" type="submit">Nhận trả</button>
                        </form>
                    @elseif($canRequestReturn)
                        <form class="inline-action-form" method="post" action="{{ route($borrowingRoutePrefix . 'return.store', $borrowRequest->id) }}" onsubmit="return confirm('Gửi yêu cầu trả thiết bị cho phiếu này?')">
                            @csrf
                            <button class="primary" type="submit">Yêu cầu trả thiết bị</button>
                        </form>
                    @endif
                    @if($canReportBorrowingDamage)
                        <button type="button" data-damage-toggle aria-expanded="{{ $damagePanelOpen ? 'true' : 'false' }}" aria-controls="damage-report-panel">Báo hỏng thiết bị</button>
                    @endif
                    @if($canConfirmReturn)
                        <a class="button primary" href="{{ route('borrowing.return.receive.create', $borrowRequest->id) }}">Tiếp nhận và xác nhận trả</a>
                    @endif
                    @if($canHandover)
                        <a class="button primary" href="{{ route('borrowing.handover.create', $borrowRequest->id) }}">Xác nhận bàn giao</a>
                    @endif
                    @if($canReview)
                        <form class="inline-action-form" method="post" action="{{ route('borrowing.approve', $borrowRequest->id) }}" onsubmit="return confirm('Bạn có chắc muốn duyệt phiếu này?')">
                            @csrf
                            <button class="primary" type="submit">Duyệt phiếu</button>
                        </form>
                        <button type="button" class="button-reject-trigger" data-reject-toggle aria-expanded="{{ $rejectPanelOpen ? 'true' : 'false' }}" aria-controls="reject-request-panel">Từ chối…</button>
                    @endif
                </div>
            @endif
            @if($canCancel)
                <form class="inline-action-form" method="post" action="{{ route($borrowingRoutePrefix . 'cancel', $borrowRequest->id) }}" onsubmit="return confirm('Bạn có chắc muốn hủy phiếu này?')">
                    @csrf
                    <button class="button-cancel" type="submit">Hủy phiếu</button>
                </form>
            @endif
        </div>
        @if($canReview)
            <div id="reject-request-panel" class="reject-panel" data-reject-panel @if($errors->has('rejection_reason')) data-autofocus-error="true" @endif @if(!$rejectPanelOpen) hidden @endif>
                <form class="reject-form" method="post" action="{{ route('borrowing.reject', $borrowRequest->id) }}" aria-label="Từ chối phiếu" novalidate data-reject-form>
                    @csrf
                    <div class="reject-field">
                        <label for="rejection_reason">Lý do từ chối</label>
                        <textarea id="rejection_reason" name="rejection_reason" rows="3" maxlength="1000" required placeholder="Nhập lý do từ chối phiếu mượn..." @if($errors->has('rejection_reason')) aria-invalid="true" aria-describedby="rejection-reason-error" @endif>{{ old('rejection_reason') }}</textarea>
                        <p id="rejection-reason-error" class="field-error" role="alert" data-reject-error @if(!$errors->has('rejection_reason')) hidden @endif>{{ $errors->first('rejection_reason') }}</p>
                    </div>
                    <div class="reject-form-actions">
                        <button class="button-danger" type="submit">Xác nhận từ chối</button>
                        <button type="button" data-reject-close>Đóng</button>
                    </div>
                </form>
            </div>
        @endif
        @if($canReportBorrowingDamage)
            <div id="damage-report-panel" class="reject-panel" data-damage-panel{{ !$damagePanelOpen ? ' hidden' : '' }}>
                @include('maintenance.partials.damage-form', [
                    'stockBalances' => collect(),
                    'handoverItems' => $damageItems,
                    'returnItems' => collect(),
                    'submissionToken' => $damageToken,
                    'maintenanceRoutePrefix' => $maintenanceRoutePrefix,
                    'inPanel' => true,
                ])
            </div>
        @endif
    </section>
@endif

@if($borrowRequest->debt_due_date)
    <section class="panel">
        <div class="heading">
            <h2>{{ $borrowRequest->has_debt ? 'Nợ thiết bị' : 'Nợ thiết bị đã hoàn tất' }}</h2>
            @if($canViewLossCases)
                <a class="button no-print" href="{{ route('borrowing.debt.print', $borrowRequest->id) }}">In cam kết</a>
            @endif
        </div>
        <div class="detail-grid">
            <div><span class="detail-label">Ngày hẹn</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->debt_due_date)->format('d/m/Y') }}</strong></div>
            <div><span class="detail-label">Nội dung cam kết</span><strong>{{ $borrowRequest->commitment_note }}</strong></div>
            @if(!$borrowRequest->has_debt)
                <div><span class="detail-label">Tiền bồi thường</span><strong>{{ $borrowRequest->compensation_amount === null ? 'Không có' : number_format((float) $borrowRequest->compensation_amount, 0, ',', '.').' đ' }}</strong></div>
                <div><span class="detail-label">Người hoàn tất</span><strong>{{ $borrowRequest->debt_settled_by_name }}</strong></div>
                <div><span class="detail-label">Thời điểm hoàn tất</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->debt_settled_at) }}</strong></div>
                @if($borrowRequest->settle_note)
                    <div><span class="detail-label">Ghi chú</span><strong>{{ $borrowRequest->settle_note }}</strong></div>
                @endif
            @endif
        </div>
        @if($canSettleDebt)
            @error('debt')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            @if($openLossCaseIds !== [])
                <div class="heading-actions debt-settle no-print">
                    @foreach($openLossCaseIds as $lossCaseId)
                        <a class="button primary" href="{{ route('maintenance.loss-cases.show', $lossCaseId) }}">Xử lý thiết bị bị mất #{{ $lossCaseId }}</a>
                    @endforeach
                </div>
            @else
                <form class="borrowing-form debt-settle no-print" method="post" action="{{ route('borrowing.debt.settle', $borrowRequest->id) }}" onsubmit="return confirm('Hoàn tất nợ của phiếu này?')">
                    @csrf
                    <div class="detail-grid">
                        @if($debtNeedsMoney)
                            <label for="compensation-amount">Tiền bồi thường (đồng)
                                <input id="compensation-amount" type="number" name="compensation_amount" min="0" max="9999999999" step="1" value="{{ old('compensation_amount') }}" required @error('compensation_amount') aria-invalid="true" @enderror>
                                @error('compensation_amount')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                            </label>
                        @endif
                        <label for="settle-note">Ghi chú
                            <input id="settle-note" type="text" name="settle_note" maxlength="1000" value="{{ old('settle_note') }}" @error('settle_note') aria-invalid="true" @enderror>
                            @error('settle_note')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                        </label>
                    </div>
                    <div class="borrowing-form-actions">
                        <button class="primary" type="submit">Hoàn tất nợ</button>
                    </div>
                </form>
            @endif
        @endif
    </section>
@endif

<section class="panel">
    <h2>Thông tin phiếu</h2>
    <div class="detail-section">
    <div class="detail-grid">
        <div><span class="detail-label">Mã phiếu</span><strong>#{{ $borrowRequest->id }}</strong></div>
        <div><span class="detail-label">Ngày đăng ký</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->submitted_at) }}</strong></div>
        <div><span class="detail-label">Thời gian nhận dự kiến</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->pickup_at) }}</strong></div>
        <div><span class="detail-label">Hạn trả</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->due_at) }}</strong></div>
        <div><span class="detail-label">Phòng sử dụng</span><strong>{{ $borrowRequest->usage_room_name ?? 'Chưa ghi' }}</strong></div>
        <div><span class="detail-label">Giờ tiết</span><strong>@if($borrowRequest->session_start_at){{ \App\Support\LocalTime::format($borrowRequest->session_start_at) }} – {{ \App\Support\LocalTime::format($borrowRequest->session_end_at) }}@else Chưa ghi @endif</strong></div>
        <div><span class="detail-label">Mục đích sử dụng</span><strong>{{ ['teaching' => 'Dạy học', 'practice' => 'Thực hành'][$borrowRequest->purpose] ?? $borrowRequest->purpose }}</strong></div>
        <div><span class="detail-label">Xác nhận mục đích lúc</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->purpose_confirmed_at) }}</strong></div>
    </div>
    </div>
    <div class="detail-section">
    <h3>Người mượn</h3>
    <div class="detail-grid">
        <div><span class="detail-label">Họ tên</span><strong @class(['borrower-name-staff' => ($borrowRequest->borrower_role_code ?? null) === 'staff'])>{{ $borrowRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Tài khoản</span><strong>{{ $borrowRequest->borrower_login }}</strong></div>
    </div>
    </div>
    <div class="detail-section">
    <h3>Xét duyệt</h3>
    <div class="detail-grid">
        <div><span class="detail-label">Người xét duyệt</span><strong>{{ $borrowRequest->reviewer_name ?? 'Chưa xét duyệt' }}</strong></div>
        <div><span class="detail-label">Thời gian xét duyệt</span>
            <strong>
                @if($borrowRequest->reviewed_at)
                    {{ \App\Support\LocalTime::format($borrowRequest->reviewed_at) }}
                @else
                    —
                @endif
            </strong>
        </div>
    </div>
    @if($borrowRequest->rejection_reason)
        <p class="detail-reason"><strong>Lý do từ chối:</strong> {{ $borrowRequest->rejection_reason }}</p>
    @endif
    </div>
</section>

<section class="panel">
    <h2>Thiết bị đăng ký mượn</h2>
    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr><th>Mã thiết bị</th><th>Tên thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng</th></tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td data-label="Mã thiết bị" class="code">{{ $item->code }}</td>
                        <td data-label="Tên thiết bị">{{ $item->equipment_name }}</td>
                        <td data-label="Phòng / vị trí">{{ $item->room_name }} / {{ $item->location_name }}</td>
                        <td data-label="Số lượng" class="num">{{ $item->quantity }}</td>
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
            <div><span class="detail-label">Thời gian bàn giao</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->handed_at) }}</strong></div>
            <div><span class="detail-label">Người giao</span><strong>{{ $borrowRequest->handed_by_name ?? '—' }}</strong></div>
            <div><span class="detail-label">Người nhận</span><strong>{{ $borrowRequest->handover_received_by_name ?? '—' }}</strong></div>
        </div>
        <div class="scroll">
            <table class="table-cards">
                <thead>
                    <tr><th>Thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng giao</th><th>Tình trạng lúc giao</th></tr>
                </thead>
                <tbody>
                    @forelse($handoverItems as $item)
                        <tr>
                            <td data-label="Thiết bị"><div class="entity-stack"><span>{{ $item->equipment_name }}</span><span class="code">{{ $item->code }}</span></div></td>
                            <td data-label="Phòng / vị trí">{{ $item->room_name }} / {{ $item->location_name }}</td>
                            <td data-label="Số lượng giao" class="num">{{ $item->quantity }}</td>
                            <td data-label="Tình trạng lúc giao">{{ $item->condition_at_handover }}</td>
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
            <div><span class="detail-label">Thời gian yêu cầu</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->return_requested_at) }}</strong></div>
            <div><span class="detail-label">Người nhận trả</span><strong>{{ $borrowRequest->return_received_by_name ?? 'Chưa xác nhận' }}</strong></div>
            <div><span class="detail-label">Thời gian nhận trả</span>
                <strong>
                    @if($borrowRequest->return_received_at)
                        {{ \App\Support\LocalTime::format($borrowRequest->return_received_at) }}
                    @else
                        —
                    @endif
                </strong>
            </div>
        </div>
        <div class="scroll">
            <table class="table-cards">
                <thead>
                    <tr><th>Thiết bị</th><th class="num">Trả</th><th class="num">Hỏng</th><th class="num">Thiếu</th><th>Vị trí nhập lại</th><th>Báo hỏng</th><th>Thiết bị bị mất</th></tr>
                </thead>
                <tbody>
                    @forelse($returnItems as $item)
                        <tr>
                            <td data-label="Thiết bị"><div class="entity-stack"><span>{{ $item->equipment_name }}</span><span class="code">{{ $item->code }}</span></div></td>
                            <td data-label="Trả" class="num">{{ $item->good_quantity }}</td>
                            <td data-label="Hỏng" class="num">{{ $item->damaged_quantity }}</td>
                            <td data-label="Thiếu" class="num">{{ $item->missing_quantity }}</td>
                            <td data-label="Vị trí nhập lại">
                                @if($item->destination_location_name)
                                    {{ $item->destination_room_name }} / {{ $item->destination_location_name }}
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="Báo hỏng">
                                @forelse($item->damage_reports as $report)
                                    <div class="meta-strip"><strong>#{{ $report->id }}</strong><span>{{ $report->quantity }} chiếc</span><span @class(['tag', 'status-tag', 'tag-pending' => in_array($report->status, ['open', 'in_progress'], true)])>{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}</span></div>
                                    <div class="activity-meta"><span>Người báo: {{ $report->reporter_name }}</span><span>{{ \App\Support\LocalTime::format($report->reported_at) }}</span></div>
                                    <small>{{ $report->description }}</small>
                                @empty
                                    <span class="muted">{{ (int) $item->damaged_quantity > 0 ? 'Chưa có báo cáo hỏng' : '—' }}</span>
                                @endforelse
                            </td>
                            <td data-label="Thiết bị bị mất">
                                @if($item->loss_case_id)
                                    @if($canViewLossCases)
                                        <a href="{{ route('maintenance.loss-cases.show', $item->loss_case_id) }}">Mã #{{ $item->loss_case_id }}</a>
                                    @else
                                        Mã #{{ $item->loss_case_id }}
                                    @endif
                                    <small>Trạng thái: {{ ['open' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$item->loss_status] ?? $item->loss_status }}</small>
                                    <span class="metric-inline"><span class="metric-pair">Tìm lại <strong>{{ $item->loss_recovered_quantity }} / {{ $item->loss_quantity }}</strong></span><span class="metric-pair">Mất hẳn <strong>{{ $item->loss_written_off_quantity }}</strong></span><span class="metric-pair">Còn <strong>{{ $item->loss_quantity - $item->loss_recovered_quantity - $item->loss_written_off_quantity }}</strong></span></span>
                                @else
                                    <span class="muted">{{ (int) $item->missing_quantity > 0 ? 'Chưa ghi nhận' : '—' }}</span>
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

<div class="print-only borrow-sign">
    <div class="report-sign">
        <p>Người mượn</p>
        <p class="report-sign-hint">Ký và ghi rõ họ tên</p>
        <p class="report-sign-name">{{ $borrowRequest->borrower_name }}</p>
    </div>
    <div class="report-sign">
        <p>Nhân viên phụ trách</p>
        <p class="report-sign-hint">Ký và ghi rõ họ tên</p>
        <p class="report-sign-name">{{ $borrowRequest->handed_by_name ?? $borrowRequest->reviewer_name ?? '' }}</p>
    </div>
</div>

<section class="panel no-print">
    <h2>Lịch sử xử lý</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="activity-meta"><span>{{ $activity->actor_name ?? 'Hệ thống' }}</span><span>{{ \App\Support\LocalTime::format($activity->happened_at) }}</span></span>
            </div>
            @foreach($activity->summary_items as $parts)
                <ul class="activity-kv-list">
                    @foreach($parts as $part)
                        <li>{{ $part }}</li>
                    @endforeach
                </ul>
            @endforeach
        </article>
    @empty
        <p class="muted">Chưa có lịch sử xử lý được ghi nhận.</p>
    @endforelse
</section>
@if($canReview || $canReportBorrowingDamage)
    <script src="/borrowing-show.js?v={{ filemtime(public_path('borrowing-show.js')) }}" defer></script>
@endif
@if($canReportBorrowingDamage)
    <script src="/damage-report.js?v={{ filemtime(public_path('damage-report.js')) }}" defer></script>
@endif
<script src="/print-report.js?v={{ filemtime(public_path('print-report.js')) }}" defer></script>
@endsection
