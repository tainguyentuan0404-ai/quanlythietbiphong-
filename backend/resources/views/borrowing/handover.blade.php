@extends('layout')
@section('title', 'Xác nhận bàn giao thiết bị')
@section('content')
<div class="handover-header">
    <h1>Xác nhận bàn giao phiếu #{{ $borrowRequest->id }}</h1>
    <div class="handover-meta">
        <span>Người nhận: <strong @class(['borrower-name-staff' => ($borrowRequest->borrower_role_code ?? null) === 'staff'])>{{ $borrowRequest->borrower_name }}</strong></span>
        <span>Giờ hẹn: <strong>{{ \App\Support\LocalTime::format($borrowRequest->pickup_at) }}</strong></span>
    </div>
</div>

<form class="panel handover-form" method="post" action="{{ route('borrowing.handover.store', $borrowRequest->id) }}">
    @csrf
    @foreach($items as $index => $item)
        @php
            $availableQty = (int) ($item->available_quantity ?? 0);
            $isShort = $availableQty < (int) $item->quantity;
        @endphp
        <section class="handover-item-card{{ $isShort ? ' is-short' : '' }}">
            <input type="hidden" name="items[{{ $index }}][request_item_id]" value="{{ $item->id }}">
            <div class="handover-item-summary">
                <div class="handover-col-equipment">
                    <span class="handover-label">Thiết bị</span>
                    <strong class="handover-equip-name">{{ $item->equipment_name }}</strong>
                    <small class="handover-equip-code"><span class="code">{{ $item->code }}</span></small>
                </div>
                <div class="handover-col-location">
                    <span class="handover-label">Phòng / tủ</span>
                    <strong class="handover-location">{{ $item->location_name }}</strong>
                    <small class="handover-room">{{ $item->room_name }}</small>
                </div>
                <div class="handover-qty-pair">
                    <div class="handover-qty-item">
                        <span class="handover-label">Cần giao</span>
                        <strong class="handover-qty-value">{{ (int) $item->quantity }} chiếc</strong>
                    </div>
                    <div class="handover-qty-item{{ $isShort ? ' is-short' : '' }}" title="Tồn tốt, sẵn sàng hiện tại" aria-label="Tồn tốt, sẵn sàng hiện tại: {{ $availableQty }} chiếc">
                        <span class="handover-label">Sẵn sàng</span>
                        <strong class="handover-qty-value">{{ $availableQty }} chiếc</strong>
                    </div>
                </div>
            </div>
            @if($isShort)
                <p class="handover-shortage" role="alert">Thiếu {{ (int) $item->quantity - $availableQty }} chiếc tại {{ $item->room_name }} / {{ $item->location_name }} (cần {{ (int) $item->quantity }} chiếc, sẵn sàng {{ $availableQty }} chiếc). Không thể bàn giao khi còn thiếu hàng.</p>
            @endif
            <div class="handover-condition-field">
                <label for="condition-{{ $index }}">Thông tin thiết bị khi giao</label>
                <textarea id="condition-{{ $index }}" name="items[{{ $index }}][condition_at_handover]" rows="2" maxlength="255"{{ trim((string) $item->specification) === '' ? ' required' : '' }} placeholder="{{ trim((string) $item->specification) === '' ? 'Ví dụ: Micro có dây, hiệu Samsung, còn nguyên dạng' : 'Đúng thiết bị yêu cầu' }}" @if($errors->has('items.'.$index.'.condition_at_handover')) aria-invalid="true" aria-describedby="condition-error-{{ $index }}" @endif>{{ old('items.'.$index.'.condition_at_handover') }}</textarea>
                @error('items.'.$index.'.condition_at_handover')
                    <p id="condition-error-{{ $index }}" class="field-error" role="alert">{{ $message }}</p>
                @enderror
            </div>
        </section>
    @endforeach
    <div class="handover-form-actions">
        <button class="primary" type="submit">Xác nhận bàn giao</button>
        <a class="button" href="{{ route('borrowing.show', $borrowRequest->id) }}">Quay lại phiếu</a>
    </div>
</form>
@endsection
