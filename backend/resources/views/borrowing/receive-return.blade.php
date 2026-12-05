@extends('layout')
@section('title', 'Tiếp nhận trả thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Tiếp nhận trả · Phiếu #{{ $returnRequest->id }}</h1>
        <p class="muted">Đối chiếu từng dòng với số đã bàn giao. Chỉ thiết bị thực tế nhận lại mới được cộng vào kho.</p>
    </div>
    <a class="button" href="{{ route('borrowing.show', $returnRequest->id) }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại phiếu</span></a>
</div>

<section class="panel">
    <h2>Thông tin yêu cầu trả</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Người mượn</span><strong @class(['borrower-name-staff' => ($returnRequest->borrower_role_code ?? null) === 'staff'])>{{ $returnRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Người gửi yêu cầu</span><strong>{{ $returnRequest->requester_name }}</strong></div>
        <div><span class="detail-label">Hạn trả</span><strong>{{ \Illuminate\Support\Carbon::parse($returnRequest->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        <div><span class="detail-label">Yêu cầu lúc</span><strong>{{ \Illuminate\Support\Carbon::parse($returnRequest->requested_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
    </div>
</section>

<form class="panel borrowing-form" method="post" action="{{ route('borrowing.return.receive.store', $returnRequest->id) }}" onsubmit="return confirm('Xác nhận số lượng tốt, hỏng, mất và cập nhật tồn kho?')">
    @csrf
    <h2>Kiểm tra thiết bị đã bàn giao</h2>
    <p class="hint">Tổng số lượng tốt + hỏng + mất phải bằng số đã bàn giao. Chọn vị trí nhận lại nếu có thiết bị tốt hoặc hỏng; thiết bị bị mất không được cộng vào tồn kho.</p>
    @foreach($items as $index => $item)
        <section class="panel borrowing-item-row">
            <input type="hidden" name="items[{{ $index }}][handover_item_id]" value="{{ $item->handover_item_id }}">
            <div class="detail-grid">
                <div><span class="detail-label">Thiết bị</span><strong><span class="code">{{ $item->code }}</span> · {{ $item->equipment_name }}</strong></div>
                <div><span class="detail-label">Phòng / vị trí lúc giao</span><strong>{{ $item->room_name }} / {{ $item->location_name }}</strong></div>
                <div><span class="detail-label">Số lượng đã bàn giao</span><strong>{{ $item->quantity }}</strong></div>
                <div><span class="detail-label">Tình trạng lúc giao</span><strong>{{ $item->condition_at_handover }}</strong></div>
            </div>
            <div class="detail-grid">
                <label for="good-{{ $index }}">Số lượng tốt
                    <input id="good-{{ $index }}" type="number" name="items[{{ $index }}][good_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.good_quantity', 0) }}" required>
                </label>
                <label for="damaged-{{ $index }}">Số lượng hỏng
                    <input id="damaged-{{ $index }}" type="number" name="items[{{ $index }}][damaged_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.damaged_quantity', 0) }}" required>
                </label>
                <label for="missing-{{ $index }}">Số lượng mất
                    <input id="missing-{{ $index }}" type="number" name="items[{{ $index }}][missing_quantity]" min="0" max="{{ $item->quantity }}" step="1" value="{{ old('items.'.$index.'.missing_quantity', 0) }}" required>
                </label>
                <label for="destination-{{ $index }}">Vị trí nhận lại <span class="muted">(bắt buộc nếu tốt hoặc hỏng được trả)</span>
                    <select id="destination-{{ $index }}" name="items[{{ $index }}][destination_location_id]">
                        <option value="">Chọn vị trí</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected((string) old('items.'.$index.'.destination_location_id') === (string) $location->id)>
                                {{ $location->room_name }} / {{ $location->name }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label for="damage-description-{{ $index }}">Mô tả hư hỏng <span class="muted">(bắt buộc nếu số lượng hỏng lớn hơn 0)</span>
                <textarea id="damage-description-{{ $index }}" name="items[{{ $index }}][damage_description]" maxlength="2000">{{ old('items.'.$index.'.damage_description') }}</textarea>
            </label>
        </section>
    @endforeach
    <button class="primary" type="submit">@include('partials.icon', ['name' => 'check2-all'])<span>Xác nhận trả và cập nhật tồn kho</span></button>
</form>
@endsection
