@extends('layout')
@section('title', 'Xác nhận bàn giao thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Xác nhận bàn giao phiếu #{{ $borrowRequest->id }}</h1>
        <p class="muted">Chỉ xác nhận sau khi đã kiểm tra đủ thiết bị tại đúng vị trí.</p>
    </div>
    <a class="button" href="{{ route('borrowing.show', $borrowRequest->id) }}">Quay lại phiếu</a>
</div>

<section class="panel">
    <h2>Thông tin nhận thiết bị</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Người nhận</span><strong>{{ $borrowRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Thời gian nhận dự kiến</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->pickup_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
    </div>
    <p class="hint">Người nhận được ghi nhận là người mượn trên phiếu. Mỗi dòng bàn giao toàn bộ số lượng đã duyệt; hệ thống không cho giao vượt tồn sẵn sàng.</p>
</section>

<form class="panel borrowing-form" method="post" action="{{ route('borrowing.handover.store', $borrowRequest->id) }}" onsubmit="return confirm('Xác nhận đã giao đủ các thiết bị và số lượng bên dưới?')">
    @csrf
    <h2>Kiểm tra thiết bị và ghi nhận tình trạng</h2>
    @foreach($items as $index => $item)
        <section class="panel borrowing-item-row">
            <input type="hidden" name="items[{{ $index }}][request_item_id]" value="{{ $item->id }}">
            <div class="detail-grid">
                <div><span class="detail-label">Thiết bị</span><strong><span class="code">{{ $item->code }}</span> · {{ $item->equipment_name }}</strong></div>
                <div><span class="detail-label">Phòng / vị trí</span><strong>{{ $item->room_name }} / {{ $item->location_name }}</strong></div>
                <div><span class="detail-label">Số lượng theo phiếu</span><strong>{{ $item->quantity }}</strong></div>
                <div><span class="detail-label">Tồn tốt, sẵn sàng hiện tại</span><strong>{{ $item->available_quantity ?? 0 }}</strong></div>
            </div>
            @if((int) ($item->available_quantity ?? 0) < (int) $item->quantity)
                <p class="hint">Tồn sẵn sàng hiện thấp hơn số lượng phiếu. Bàn giao sẽ bị từ chối nếu tình trạng này chưa được xử lý.</p>
            @endif
            <label for="condition-{{ $index }}">Tình trạng lúc bàn giao
                <textarea id="condition-{{ $index }}" name="items[{{ $index }}][condition_at_handover]" maxlength="255" required>{{ old('items.'.$index.'.condition_at_handover') }}</textarea>
            </label>
        </section>
    @endforeach
    <button class="primary" type="submit">Xác nhận bàn giao và cập nhật tồn kho</button>
</form>
@endsection
