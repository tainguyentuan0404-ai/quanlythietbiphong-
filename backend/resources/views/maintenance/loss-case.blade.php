@extends('layout')
@section('title', 'Chi tiết thiết bị bị mất')
@section('content')
@php
    $stockState = fn ($condition, $use) => (['good' => 'Tốt', 'damaged' => 'Hỏng', 'unknown' => 'Chưa rõ'][$condition] ?? 'Không rõ').', '.(['ready' => 'sẵn sàng', 'blocked' => 'chờ xử lý', 'maintenance' => 'đang bảo trì', 'retired' => 'bỏ luôn'][$use] ?? 'không rõ');
@endphp
<div class="heading">
    <div class="heading-title">
        <h1>Thiết bị bị mất #{{ $lossCase->id }}</h1>
        <span @class(['tag', 'status-tag', 'tag-pending' => $lossCase->status !== 'closed'])>{{ $lossCase->status === 'closed' ? 'Đã xử lý' : 'Đang xử lý' }}</span>
    </div>
    <div class="heading-actions">
        <a class="button" href="{{ route('maintenance.loss-cases.index') }}">Quay lại danh sách</a>
    </div>
</div>

<section class="panel">
    <h2>Thông tin thiết bị bị mất</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Thiết bị</span><span class="entity-stack"><strong>{{ $lossCase->equipment_name }}</strong><span class="code">{{ $lossCase->equipment_code }}</span></span></div>
        <div><span class="detail-label">Phiếu mượn</span><strong><a href="{{ route('borrowing.show', $lossCase->request_id) }}">#{{ $lossCase->request_id }}</a></strong></div>
        <div><span class="detail-label">Người mượn</span><strong @class(['borrower-name-staff' => ($lossCase->borrower_role_code ?? null) === 'staff'])>{{ $lossCase->borrower_name }}</strong></div>
        <div><span class="detail-label">Vị trí nhập trả ban đầu</span><strong>{{ $lossCase->return_room_name ? $lossCase->return_room_name.' / '.$lossCase->return_location_name : 'Không có thiết bị thực tế được trả tại thời điểm ghi nhận mất' }}</strong></div>
        <div><span class="detail-label">Số lượng mất</span><strong>{{ $lossCase->quantity }}</strong></div>
        <div><span class="detail-label">Đã tìm lại</span><strong>{{ $lossCase->recovered_quantity }}</strong></div>
        <div><span class="detail-label">Xác nhận mất hẳn</span><strong>{{ $lossCase->written_off_quantity }}</strong></div>
        <div><span class="detail-label">Còn chưa tìm thấy</span><strong>{{ $lossCase->quantity - $lossCase->recovered_quantity - $lossCase->written_off_quantity }}</strong></div>
        @if($lossCase->status === 'closed')
            <div><span class="detail-label">Người xử lý xong</span><strong>{{ $lossCase->resolver_name ?? '—' }}</strong></div>
            <div><span class="detail-label">Thời điểm xử lý xong</span><strong>{{ $lossCase->resolved_at ? \App\Support\LocalTime::format($lossCase->resolved_at) : '—' }}</strong></div>
        @endif
    </div>
</section>

@if($damageReports->isNotEmpty())
    <section class="panel">
        <h2>Báo cáo hư hỏng liên quan</h2>
        @foreach($damageReports as $report)
            <article class="activity-entry">
                <div class="activity-heading">
                    <span class="meta-strip"><strong>Báo cáo #{{ $report->id }}</strong><span>{{ $report->quantity }} chiếc</span><span @class(['tag', 'status-tag', 'tag-pending' => in_array($report->status, ['open', 'in_progress'], true)])>{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}</span></span>
                    <span class="activity-meta"><span>{{ $report->reporter_name }}</span><span>{{ \App\Support\LocalTime::format($report->reported_at) }}</span></span>
                </div>
                <p>{{ $report->description }}</p>
            </article>
        @endforeach
    </section>
@endif

@if($recoveries->isNotEmpty())
    <section class="panel">
        <h2>Các lần tìm lại đã nhập kho</h2>
        <div class="scroll">
            <table class="table-cards">
                <thead>
                    <tr><th>Thời điểm</th><th>Số lượng</th><th>Tình trạng / nhóm</th><th>Vị trí nhập kho</th><th>Người xử lý</th></tr>
                </thead>
                <tbody>
                    @foreach($recoveries as $recovery)
                        <tr>
                            <td data-label="Thời điểm">{{ \App\Support\LocalTime::format($recovery->happened_at) }}</td>
                            <td data-label="Số lượng" class="num">{{ $recovery->quantity }}</td>
                            <td data-label="Tình trạng / nhóm">{{ $stockState($recovery->physical_condition, $recovery->use_state) }}</td>
                            <td data-label="Vị trí nhập kho">{{ $recovery->room_name }} / {{ $recovery->location_name }}</td>
                            <td data-label="Người xử lý">{{ $recovery->actor_name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if($lossCase->status === 'open')
    <form class="panel borrowing-form" method="post" action="{{ route('maintenance.loss-cases.resolve', $lossCase->id) }}" onsubmit="return confirm('Lưu số lượng tìm lại và mất hẳn lần này?')">
        @csrf
        <input type="hidden" name="recovered_seen" value="{{ $lossCase->recovered_quantity }}">
        <input type="hidden" name="written_off_seen" value="{{ $lossCase->written_off_quantity }}">
        <h2>Cập nhật kết quả tìm</h2>
        @error('loss_case')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <div class="detail-grid">
            <label for="recovered-now">Tìm lại lần này
                <input id="recovered-now" type="number" name="recovered_now" min="0" max="{{ $lossCase->quantity - $lossCase->recovered_quantity - $lossCase->written_off_quantity }}" step="1" value="{{ old('recovered_now', 0) }}" required>
                @error('recovered_now')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <label for="written-off-now">Mất hẳn lần này
                <input id="written-off-now" type="number" name="written_off_now" min="0" max="{{ $lossCase->quantity - $lossCase->recovered_quantity - $lossCase->written_off_quantity }}" step="1" value="{{ old('written_off_now', 0) }}" required>
                @error('written_off_now')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
        </div>
        <h3>Thiết bị tìm lại</h3>
        <div class="detail-grid">
            <label for="physical-condition">Tình trạng thiết bị tìm lại
                <select id="physical-condition" name="physical_condition">
                    <option value="">Chọn tình trạng</option>
                    <option value="good" @selected(old('physical_condition') === 'good')>Tốt</option>
                    <option value="damaged" @selected(old('physical_condition') === 'damaged')>Hỏng</option>
                </select>
                @error('physical_condition')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <label for="destination-location">Vị trí nhập kho
                <select id="destination-location" name="destination_location_id">
                    <option value="">Chọn vị trí</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected((string) old('destination_location_id') === (string) $location->id)>
                            {{ $location->room_name }} / {{ $location->name }}
                        </option>
                    @endforeach
                </select>
                @error('destination_location_id')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
        </div>
        <label for="damage-description">Mô tả hư hỏng <span class="muted">(bắt buộc nếu thiết bị tìm lại ở tình trạng hỏng)</span>
            <textarea id="damage-description" name="damage_description" maxlength="2000">{{ old('damage_description') }}</textarea>
            @error('damage_description')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <button class="primary" type="submit">Lưu kết quả</button>
    </form>
@endif

<section class="panel">
    <h2>Lịch sử xử lý</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="activity-meta"><span>{{ $activity->actor_name ?? 'Hệ thống' }}</span><span>{{ \App\Support\LocalTime::format($activity->happened_at) }}</span></span>
            </div>
            @if($activity->summary_items)
                <ul class="activity-kv-list">
                    @foreach($activity->summary_items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có lịch sử xử lý.</p>
    @endforelse
</section>
@endsection
