@extends('layout')
@section('title', 'Chi tiết hồ sơ thất lạc')
@section('content')
@php
    $stockState = fn ($condition, $use) => (['good' => 'Tốt', 'damaged' => 'Hỏng', 'unknown' => 'Chưa rõ'][$condition] ?? 'Không rõ').', '.(['ready' => 'sẵn sàng', 'blocked' => 'chờ xử lý', 'maintenance' => 'đang bảo trì', 'retired' => 'thanh lý'][$use] ?? 'không rõ');
@endphp
<div class="heading">
    <div>
        <h1>Hồ sơ thất lạc #{{ $lossCase->id }}</h1>
        <span class="tag status-tag">{{ $lossCase->status === 'closed' ? 'Đã xử lý' : 'Đang xử lý' }}</span>
    </div>
    <a class="button" href="{{ route('maintenance.loss-cases.index') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại danh sách</span></a>
</div>

<section class="panel">
    <h2>Thông tin hồ sơ</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Thiết bị</span><span class="entity-stack"><strong>{{ $lossCase->equipment_name }}</strong><span class="code">{{ $lossCase->equipment_code }}</span></span></div>
        <div><span class="detail-label">Phiếu mượn</span><strong><a href="{{ route('borrowing.show', $lossCase->request_id) }}">#{{ $lossCase->request_id }}</a></strong></div>
        <div><span class="detail-label">Người mượn</span><strong @class(['borrower-name-staff' => ($lossCase->borrower_role_code ?? null) === 'staff'])>{{ $lossCase->borrower_name }}</strong></div>
        <div><span class="detail-label">Dòng bàn giao</span><strong>#{{ $lossCase->handover_item_id }}</strong></div>
        <div><span class="detail-label">Vị trí nhập trả ban đầu</span><strong>{{ $lossCase->return_room_name ? $lossCase->return_room_name.' / '.$lossCase->return_location_name : 'Không có thiết bị thực tế được trả tại thời điểm ghi nhận mất' }}</strong></div>
        <div><span class="detail-label">Số lượng thất lạc</span><strong>{{ $lossCase->quantity }}</strong></div>
        <div><span class="detail-label">Đã thu hồi</span><strong>{{ $lossCase->recovered_quantity }}</strong></div>
        <div><span class="detail-label">Đã ghi giảm</span><strong>{{ $lossCase->written_off_quantity }}</strong></div>
        <div><span class="detail-label">Còn phải xử lý</span><strong>{{ $lossCase->quantity - $lossCase->recovered_quantity - $lossCase->written_off_quantity }}</strong></div>
        @if($lossCase->status === 'closed')
            <div><span class="detail-label">Người đóng hồ sơ</span><strong>{{ $lossCase->resolver_name ?? '—' }}</strong></div>
            <div><span class="detail-label">Thời điểm đóng</span><strong>{{ $lossCase->resolved_at ? \Illuminate\Support\Carbon::parse($lossCase->resolved_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—' }}</strong></div>
        @endif
    </div>
</section>

@if($damageReports->isNotEmpty())
    <section class="panel">
        <h2>Báo cáo hư hỏng liên quan</h2>
        @foreach($damageReports as $report)
            <article class="activity-entry">
                <div class="activity-heading">
                    <span class="meta-strip"><strong>Báo cáo #{{ $report->id }}</strong><span>{{ $report->quantity }} chiếc</span><span class="tag status-tag">{{ ['open' => 'Chờ tiếp nhận', 'in_progress' => 'Đang xử lý', 'closed' => 'Đã xử lý'][$report->status] ?? $report->status }}</span></span>
                    <span class="activity-meta"><span>{{ $report->reporter_name }}</span><span>{{ \Illuminate\Support\Carbon::parse($report->reported_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</span></span>
                </div>
                <p>{{ $report->description }}</p>
            </article>
        @endforeach
    </section>
@endif

@if($recoveries->isNotEmpty())
    <section class="panel">
        <h2>Các lần thu hồi đã nhập kho</h2>
        <div class="scroll">
            <table>
                <thead>
                    <tr><th>Thời điểm</th><th>Số lượng</th><th>Tình trạng / nhóm</th><th>Vị trí nhập kho</th><th>Người xử lý</th></tr>
                </thead>
                <tbody>
                    @foreach($recoveries as $recovery)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($recovery->happened_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</td>
                            <td class="num">{{ $recovery->quantity }}</td>
                            <td>{{ $stockState($recovery->physical_condition, $recovery->use_state) }}</td>
                            <td>{{ $recovery->room_name }} / {{ $recovery->location_name }}</td>
                            <td>{{ $recovery->actor_name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if($lossCase->status === 'open')
    <form class="panel borrowing-form" method="post" action="{{ route('maintenance.loss-cases.resolve', $lossCase->id) }}" onsubmit="return confirm('Lưu số lượng thu hồi và ghi giảm mới cho hồ sơ này?')">
        @csrf
        <h2>Cập nhật tiến độ xử lý</h2>
        @error('loss_case')<p class="field-error" role="alert">{{ $message }}</p>@enderror
        <div class="detail-grid">
            <label for="recovered-quantity">Tổng số lượng đã thu hồi
                <input id="recovered-quantity" type="number" name="recovered_quantity" min="{{ $lossCase->recovered_quantity }}" max="{{ $lossCase->quantity }}" step="1" value="{{ old('recovered_quantity', $lossCase->recovered_quantity) }}" required>
                @error('recovered_quantity')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <label for="written-off-quantity">Tổng số lượng đã ghi giảm
                <input id="written-off-quantity" type="number" name="written_off_quantity" min="{{ $lossCase->written_off_quantity }}" max="{{ $lossCase->quantity }}" step="1" value="{{ old('written_off_quantity', $lossCase->written_off_quantity) }}" required>
                @error('written_off_quantity')<span class="field-error" role="alert">{{ $message }}</span>@enderror
            </label>
        </div>
        <h3>Thông tin đợt thu hồi mới</h3>
        <div class="detail-grid">
            <label for="physical-condition">Tình trạng thiết bị thu hồi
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
        <label for="damage-description">Mô tả hư hỏng <span class="muted">(bắt buộc nếu thiết bị thu hồi ở tình trạng hỏng)</span>
            <textarea id="damage-description" name="damage_description" maxlength="2000">{{ old('damage_description') }}</textarea>
            @error('damage_description')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <button class="primary" type="submit">@include('partials.icon', ['name' => 'check2-all'])<span>Lưu tiến độ hồ sơ</span></button>
    </form>
@endif

<section class="panel">
    <h2>Lịch sử xử lý</h2>
    @forelse($activityLogs as $activity)
        <article class="activity-entry">
            <div class="activity-heading">
                <strong>{{ $activity->action_label }}</strong>
                <span class="activity-meta"><span>{{ $activity->actor_name ?? 'Hệ thống' }}</span><span>{{ \Illuminate\Support\Carbon::parse($activity->happened_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</span></span>
            </div>
            @if($activity->details)
                <ul class="activity-details">
                    @foreach($activity->details as $key => $value)
                        <li>{{ str_replace('_', ' ', (string) $key) }}: {{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ($value ?? '—') }}</li>
                    @endforeach
                </ul>
            @endif
        </article>
    @empty
        <p class="muted">Chưa có lịch sử xử lý hồ sơ.</p>
    @endforelse
</section>
@endsection
