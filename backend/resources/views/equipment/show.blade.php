@extends('layout')
@section('title', $equipment->name)
@section('content')
@php
    $canManage = auth()->user()->canManageEquipment();
    $editModalOpen = $canManage && (session('_equipment_modal') === 'edit' || ($errors->any() && old('edit_mode') === 'modal'));
    $isReceiptOld = old('form_kind') === 'receipt';
    $isTransferOld = old('form_kind') === 'transfer';
    $actionLabels = [
        'opening' => 'Nhập tồn đầu',
        'create' => 'Thêm loại thiết bị',
        'update' => 'Sửa thông tin',
        'receipt' => 'Nhập thêm',
        'transfer' => 'Chuyển tủ',
        'retire' => 'Thanh lý',
        'deactivate' => 'Ngừng sử dụng',
        'activate' => 'Dùng lại',
    ];
@endphp
<div class="heading"><div><h1>{{ $equipment->name }}</h1><span class="code">{{ $equipment->code }}</span></div>
    <div class="heading-actions">
        <a class="button" href="/equipment">Quay lại</a>
        @if($canManage)<a class="button" href="/equipment/{{ $equipment->id }}/edit" data-open-equipment-modal="equipment-edit-dialog">Sửa thông tin</a>@endif
        @if($canManage)<form method="post" action="{{ route('equipment.toggle', $equipment->id) }}" @if($equipment->is_active) data-confirm="Ngừng sử dụng {{ $equipment->name }}?" @endif>@csrf<button type="submit">{{ $equipment->is_active ? 'Ngừng sử dụng' : 'Dùng lại' }}</button></form>@endif
    </div>
</div>
<section class="panel"><h2>Thông tin loại</h2>
    <p>Nhóm: {{ $equipment->category ?: 'Chưa ghi' }}</p><p>Thông số: {{ $equipment->specification ?: 'Chưa ghi' }}</p>
    <div class="qr-inline">
        @if($qrSvg){!! $qrSvg !!}@endif
        <div>
            <p>Mã QR: {{ $equipment->qr_code }}</p>
            @if($canManage && $qrSvg)
                <a class="button" href="/equipment/qr-print?equipment_type_id={{ $equipment->id }}">@include('partials.icon', ['name' => 'printer'])<span>In tem QR</span></a>
            @endif
        </div>
    </div>
</section>
<section class="panel"><h2>Số lượng theo vị trí</h2>@include('equipment.stock', ['showType' => false])</section>
@if($canManage)
    @if(!$equipment->is_active)
        <section class="panel"><p class="hint">Loại thiết bị đã ngừng sử dụng nên không thể nhập thêm hoặc chuyển tủ.</p></section>
    @else
        <div class="stock-actions-grid">
            <section class="panel" aria-labelledby="receipt-heading">
                <h2 id="receipt-heading">Nhập thêm</h2>
                @if($locations->isEmpty())
                    <p class="hint">Chưa có tủ đang hoạt động để nhập thêm.</p>
                @else
                    <form class="fields" method="post" action="/equipment/{{ $equipment->id }}/receipts">
                        @csrf
                        <input type="hidden" name="form_kind" value="receipt">
                        <input type="hidden" name="token" value="{{ $receiptToken }}">
                        <label>Tủ nhận
                            <select name="location_id" required>
                                <option value="">Chọn tủ nhận</option>
                                @foreach($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected($isReceiptOld && (int) old('location_id') === (int) $loc->id)>{{ $loc->room }} / {{ $loc->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Số lượng nhập thêm
                            <input type="number" name="quantity" min="1" max="4294967295" step="1" value="{{ $isReceiptOld ? old('quantity', 1) : 1 }}" required>
                        </label>
                        <label>Lý do (tùy chọn)
                            <input type="text" name="reason" maxlength="500" value="{{ $isReceiptOld ? old('reason') : '' }}" placeholder="Ví dụ: Mua bổ sung đầu học kỳ">
                        </label>
                        <button class="primary" type="submit">Lưu nhập thêm</button>
                    </form>
                @endif
            </section>
            <section class="panel" aria-labelledby="transfer-heading">
                <h2 id="transfer-heading">Chuyển tủ</h2>
                @if($transferSources->isEmpty())
                    <p class="hint">Chưa có tủ nào có thiết bị tốt, sẵn sàng để chuyển.</p>
                @else
                    <form class="fields" method="post" action="/equipment/{{ $equipment->id }}/transfers">
                        @csrf
                        <input type="hidden" name="form_kind" value="transfer">
                        <input type="hidden" name="token" value="{{ $transferToken }}">
                        <label>Tủ nguồn
                            <select name="from_location_id" required>
                                <option value="">Chọn tủ nguồn</option>
                                @foreach($transferSources as $src)
                                    <option value="{{ $src->id }}" @selected($isTransferOld && (int) old('from_location_id') === (int) $src->id)>{{ $src->room }} / {{ $src->name }} (Sẵn sàng: {{ $src->ready }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Tủ đích
                            <select name="to_location_id" required>
                                <option value="">Chọn tủ đích</option>
                                @foreach($locations as $loc)
                                    <option value="{{ $loc->id }}" @selected($isTransferOld && (int) old('to_location_id') === (int) $loc->id)>{{ $loc->room }} / {{ $loc->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Số lượng chuyển
                            <input type="number" name="quantity" min="1" max="4294967295" step="1" value="{{ $isTransferOld ? old('quantity', 1) : 1 }}" required>
                        </label>
                        <label>Lý do (tùy chọn)
                            <input type="text" name="reason" maxlength="500" value="{{ $isTransferOld ? old('reason') : '' }}" placeholder="Ví dụ: Điều phối phục vụ ca thực hành">
                        </label>
                        <button class="primary" type="submit">Xác nhận chuyển tủ</button>
                    </form>
                @endif
            </section>
        </div>
    @endif
@endif
@if($canManage && $retireSources->isNotEmpty())
<section class="panel retire-panel" aria-labelledby="retire-heading">
    <h2 id="retire-heading">Thanh lý</h2>
    <form class="fields" method="post" action="{{ route('equipment.retire', $equipment->id) }}" data-confirm="Thanh lý thiết bị đã chọn? Thao tác này không hoàn tác được.">
        @csrf
        <input type="hidden" name="token" value="{{ $retireToken }}">
        <label>Nơi thanh lý
            <select name="balance_id" required>
                <option value="">Chọn tủ</option>
                @foreach($retireSources as $source)
                    <option value="{{ $source->id }}">{{ $source->room }} / {{ $source->name }} ({{ $source->use_state === 'ready' ? 'Sẵn sàng' : 'Hỏng' }}: {{ $source->quantity }})</option>
                @endforeach
            </select>
        </label>
        <label>Số lượng thanh lý<input type="number" name="quantity" min="1" step="1" required></label>
        <label>Lý do<input type="text" name="reason" maxlength="500" required></label>
        <button type="submit">Thanh lý</button>
    </form>
</section>
@endif
<section class="panel"><h2>Lịch sử thay đổi</h2>
        @forelse($history as $event)
            @php
                $details = json_decode($event->details_json ?? '{}', true) ?: [];
                $eventQty = $event->action === 'opening'
                    ? $event->opening_quantity
                    : ($details['quantity'] ?? null);
                $eventLocId = $details['location_id'] ?? $event->balance_location_id ?? null;
                $eventLocLabel = $eventLocId ? ($locationLabels[$eventLocId] ?? null) : null;
                $fromLocLabel = isset($details['from_location_id']) ? ($locationLabels[$details['from_location_id']] ?? null) : null;
                $toLocLabel = isset($details['to_location_id']) ? ($locationLabels[$details['to_location_id']] ?? null) : null;
                $eventReason = isset($details['reason']) && trim((string) $details['reason']) !== '' ? trim((string) $details['reason']) : null;
            @endphp
            <article class="activity-entry">
                <strong>{{ $actionLabels[$event->action] ?? $event->action }}</strong>
                @if($eventQty !== null || $eventLocLabel || ($fromLocLabel && $toLocLabel) || $eventReason)
                    <ul class="activity-kv-list">
                        @if($eventQty !== null)<li class="kv-inline"><span>Số lượng</span><span>{{ (int) $eventQty }} chiếc</span></li>@endif
                        @if($event->action === 'transfer' && $fromLocLabel && $toLocLabel)
                            <li class="kv-inline"><span>Vị trí</span><span>{{ $fromLocLabel }} → {{ $toLocLabel }}</span></li>
                        @elseif($eventLocLabel)
                            <li class="kv-inline"><span>Vị trí</span><span>{{ $eventLocLabel }}</span></li>
                        @endif
                        @if($eventReason)<li class="kv-inline"><span>Lý do</span><span>{{ $eventReason }}</span></li>@endif
                    </ul>
                @endif
                <div class="activity-meta"><span>{{ $event->full_name ?? 'Hệ thống' }}</span><span>{{ \Illuminate\Support\Carbon::parse($event->happened_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</span></div>
            </article>
        @empty<p class="empty-state">Chưa có lịch sử cho loại này.</p>@endforelse
</section>
@if($canManage)
    <dialog id="equipment-edit-dialog" class="equipment-modal" data-equipment-dialog aria-labelledby="equipment-edit-modal-title" @if($editModalOpen) open data-initial-open="1" @endif>
        <div class="equipment-modal-card">
            <div class="equipment-modal-head">
                <h2 id="equipment-edit-modal-title">Sửa thông tin thiết bị</h2>
                <button type="button" class="equipment-modal-close" data-close-equipment-modal aria-label="Đóng hộp thoại">
                    @include('partials.icon', ['name' => 'x-lg', 'size' => 16])
                </button>
            </div>
            <form class="fields equipment-modal-form" method="post" action="/equipment/{{ $equipment->id }}" data-equipment-modal-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="edit_mode" value="modal">
                @include('equipment._fields', [
                    'equipment' => $equipment,
                    'token' => $editToken,
                    'locations' => collect(),
                    'fieldIdPrefix' => 'equipment-edit-modal-',
                    'autofocusName' => false,
                ])
                @if(!$isReceiptOld && !$isTransferOld)
                    @error('token')
                        <div class="equipment-modal-conflict" role="alert">
                            <p class="field-error">{{ $message }}</p>
                            <a class="button" href="/equipment/{{ $equipment->id }}">Tải bản mới nhất</a>
                        </div>
                    @enderror
                @endif
                <div class="equipment-modal-actions">
                    <button class="primary" type="submit" data-equipment-modal-submit>Lưu thiết bị</button>
                    <button type="button" class="button" data-close-equipment-modal>Hủy</button>
                </div>
            </form>
        </div>
    </dialog>
    <script src="/equipment-modal.js?v={{ filemtime(public_path('equipment-modal.js')) }}" defer></script>
@endif
@endsection
