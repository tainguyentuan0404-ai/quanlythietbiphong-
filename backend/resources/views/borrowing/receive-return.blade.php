@extends('layout')
@section('title', 'Tiếp nhận trả thiết bị')
@section('content')
<div class="handover-header">
    <h1>Tiếp nhận trả phiếu #{{ $returnRequest->id }}</h1>
    <div class="handover-meta">
        <span>Người mượn: <strong @class(['borrower-name-staff' => ($returnRequest->borrower_role_code ?? null) === 'staff'])>{{ $returnRequest->borrower_name }}</strong></span>
        <span>Hạn trả: <strong>{{ \App\Support\LocalTime::format($returnRequest->due_at) }}</strong></span>
    </div>
</div>

@php
    $oldItems = collect(old('items', []));
    $showDebt = $oldItems->sum(fn ($line) => (int) ($line['damaged_quantity'] ?? 0) + (int) ($line['missing_quantity'] ?? 0)) > 0;
@endphp
<form class="panel borrowing-form" data-receive-form method="post" action="{{ route('borrowing.return.receive.store', $returnRequest->id) }}" onsubmit="return confirm('Xác nhận số lượng trả, hỏng, thiếu và cập nhật tồn kho?')">
    @csrf
    <h2>Kiểm tra thiết bị đã bàn giao</h2>
    @foreach($items as $index => $item)
        <div class="borrowing-item-row">
            <input type="hidden" name="items[{{ $index }}][handover_item_id]" value="{{ $item->handover_item_id }}">
            <div class="detail-grid">
                <div><span class="detail-label">Thiết bị</span><span class="entity-stack"><strong>{{ $item->equipment_name }}</strong><span class="code">{{ $item->code }}</span></span></div>
                <div><span class="detail-label">Phòng / vị trí lúc giao</span><strong>{{ $item->room_name }} / {{ $item->location_name }}</strong></div>
                <div><span class="detail-label">Số lượng đã bàn giao</span><strong>{{ $item->quantity }}</strong></div>
                <div><span class="detail-label">Tình trạng lúc giao</span><strong>{{ $item->condition_at_handover }}</strong></div>
            </div>
            <div class="detail-grid">
                <label for="good-{{ $index }}">Số lượng trả
                    <input id="good-{{ $index }}" type="number" name="items[{{ $index }}][good_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.good_quantity', $item->quantity) }}" required>
                </label>
                <label for="damaged-{{ $index }}">Trả nhưng bị hỏng
                    <input id="damaged-{{ $index }}" type="number" name="items[{{ $index }}][damaged_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.damaged_quantity', 0) }}" required>
                </label>
                <label for="missing-{{ $index }}">Số lượng thiếu
                    <input id="missing-{{ $index }}" type="number" name="items[{{ $index }}][missing_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.missing_quantity', 0) }}" required>
                </label>
                <label for="destination-{{ $index }}">Vị trí nhận lại
                    <select id="destination-{{ $index }}" name="items[{{ $index }}][destination_location_id]">
                        <option value="">Chọn vị trí</option>
                        @foreach(collect($locations)->groupBy('room_name') as $roomName => $roomLocations)
                            <optgroup label="{{ $roomName }}">
                                @foreach($roomLocations as $location)
                                    <option value="{{ $location->id }}" @selected((string) old('items.'.$index.'.destination_location_id', $item->source_location_id) === (string) $location->id)>
                                        {{ $location->name }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </label>
            </div>
            @php $typed = $oldItems->has($index) ? (int) ($oldItems[$index]['good_quantity'] ?? 0) + (int) ($oldItems[$index]['damaged_quantity'] ?? 0) + (int) ($oldItems[$index]['missing_quantity'] ?? 0) : (int) $item->quantity; @endphp
            <p role="status" data-return-total="{{ $item->quantity }}">Đã nhập {{ $typed }}/{{ $item->quantity }}</p>
            <label for="damage-description-{{ $index }}" data-damage-note{{ (int) old('items.'.$index.'.damaged_quantity', 0) > 0 || $errors->has('items.'.$index.'.damage_description') ? '' : ' hidden' }}>Mô tả hư hỏng
                <textarea id="damage-description-{{ $index }}" name="items[{{ $index }}][damage_description]" maxlength="2000">{{ old('items.'.$index.'.damage_description') }}</textarea>
            </label>
        </div>
    @endforeach
    <fieldset class="debt-fields" data-debt-fields{{ $showDebt ? '' : ' hidden disabled' }}>
        <legend>Cam kết trả nợ</legend>
        <label for="debt-due-date">Ngày hẹn
            <input id="debt-due-date" type="date" name="debt_due_date" min="{{ now(\App\Support\LocalTime::ZONE)->toDateString() }}" value="{{ old('debt_due_date') }}" required @error('debt_due_date') aria-invalid="true" @enderror>
            @error('debt_due_date')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <label for="commitment-note">Nội dung cam kết
            <textarea id="commitment-note" name="commitment_note" rows="3" maxlength="1000" required placeholder="Ví dụ: Tìm lại hoặc mua trả đúng loại" @error('commitment_note') aria-invalid="true" @enderror>{{ old('commitment_note') }}</textarea>
            @error('commitment_note')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
    </fieldset>
    <div class="borrowing-form-actions">
        <button class="primary" type="submit">Xác nhận trả và cập nhật tồn kho</button>
        <a class="button" href="{{ route('borrowing.show', $returnRequest->id) }}">Quay lại phiếu</a>
    </div>
</form>
<script src="/receive-return.js?v={{ filemtime(public_path('receive-return.js')) }}" defer></script>
@endsection
