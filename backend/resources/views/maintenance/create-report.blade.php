@extends('layout')
@section('title', 'Báo hỏng thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Báo hỏng thiết bị</h1>
        <p class="muted">Chọn nguồn thiết bị và số lượng thực tế bị hỏng. Hệ thống kiểm tra lại dữ liệu trước khi ghi nhận.</p>
    </div>
    <a class="button" href="{{ route('maintenance.index') }}">Quay lại danh sách</a>
</div>

<form class="panel borrowing-form" method="post" action="{{ route('maintenance.reports.store') }}">
    @csrf
    <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">

    <label for="damage-source">Thiết bị và nguồn phát hiện hỏng
        <select id="damage-source" name="source" required>
            <option value="">Chọn thiết bị / nguồn</option>
            @if($stockBalances->isNotEmpty())
                <optgroup label="Thiết bị đang sẵn sàng tại kho">
                    @foreach($stockBalances as $balance)
                        <option value="stock:{{ $balance->id }}" @selected(old('source') === 'stock:'.$balance->id)>
                            {{ $balance->equipment_code }} · {{ $balance->equipment_name }} — {{ $balance->room_name }} / {{ $balance->location_name }} (tối đa {{ $balance->quantity }})
                        </option>
                    @endforeach
                </optgroup>
            @endif
            @if($handoverItems->isNotEmpty())
                <optgroup label="Thiết bị đang được mượn">
                    @foreach($handoverItems as $item)
                        <option value="handover:{{ $item->id }}" @selected(old('source') === 'handover:'.$item->id)>
                            {{ $item->equipment_code }} · {{ $item->equipment_name }} — phiếu #{{ $item->request_id }} (tối đa {{ $item->reportable_quantity }})
                        </option>
                    @endforeach
                </optgroup>
            @endif
            @if($returnItems->isNotEmpty())
                <optgroup label="Thiết bị đã xác nhận hỏng khi trả">
                    @foreach($returnItems as $item)
                        <option value="return:{{ $item->id }}" @selected(old('source') === 'return:'.$item->id)>
                            {{ $item->equipment_code }} · {{ $item->equipment_name }} — phiếu #{{ $item->request_id }} (còn có thể ghi nhận {{ $item->reportable_quantity }})
                        </option>
                    @endforeach
                </optgroup>
            @endif
        </select>
    </label>

    @if($stockBalances->isEmpty() && $handoverItems->isEmpty() && $returnItems->isEmpty())
        <p class="empty-state">Hiện không có thiết bị thuộc phạm vi của bạn để chọn báo hỏng.</p>
    @endif

    <p class="hint">Thiết bị báo hỏng tại kho sẽ được chuyển từ nhóm good/ready sang damaged/blocked trong cùng giao dịch. Báo hỏng thiết bị đang mượn không tự cộng thiết bị về kho. Hỏng phát hiện khi tiếp nhận trả thường được ghi tự động cùng phiếu trả.</p>

    <label for="damage-quantity">Số lượng hỏng
        <input id="damage-quantity" type="number" name="quantity" min="1" max="4294967295" step="1" value="{{ old('quantity', 1) }}" required>
    </label>

    <label for="damage-description">Mô tả sự cố
        <textarea id="damage-description" name="description" rows="5" maxlength="5000" required>{{ old('description') }}</textarea>
    </label>

    <div class="borrowing-form-actions">
        <button class="primary" type="submit" @disabled($stockBalances->isEmpty() && $handoverItems->isEmpty() && $returnItems->isEmpty())>Gửi báo cáo</button>
        <a href="{{ route('maintenance.index') }}">Hủy</a>
    </div>
</form>
@endsection
