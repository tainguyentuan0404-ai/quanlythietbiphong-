@extends('layout')
@section('title', 'Yêu cầu trả thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Yêu cầu trả thiết bị · Phiếu #{{ $borrowRequest->id }}</h1>
        <p class="muted">Yêu cầu này sẽ chuyển đến nhân viên tiếp nhận. Kho chưa được cập nhật cho đến khi trả được xác nhận.</p>
    </div>
    <a class="button" href="{{ route('borrowing.show', $borrowRequest->id) }}">Quay lại phiếu</a>
</div>

<section class="panel">
    <h2>Thông tin phiếu và người mượn</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Mã phiếu</span><strong>#{{ $borrowRequest->id }}</strong></div>
        <div><span class="detail-label">Người mượn</span><strong>{{ $borrowRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Hạn trả</span><strong>{{ \Illuminate\Support\Carbon::parse($borrowRequest->due_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</strong></div>
        <div><span class="detail-label">Trạng thái</span><strong>Đang mượn</strong></div>
    </div>
</section>

<section class="panel">
    <h2>Danh sách thiết bị đã nhận</h2>
    <div class="scroll">
        <table>
            <thead>
                <tr><th>Mã thiết bị</th><th>Thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng đã nhận</th><th>Tình trạng lúc giao</th></tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td class="code">{{ $item->code }}</td>
                        <td>{{ $item->equipment_name }}</td>
                        <td>{{ $item->room_name }} / {{ $item->location_name }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                        <td>{{ $item->condition_at_handover }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<form class="panel borrowing-form" method="post" action="{{ route('borrowing.return.store', $borrowRequest->id) }}" onsubmit="return confirm('Gửi yêu cầu tiếp nhận trả thiết bị cho phiếu này?')">
    @csrf
    <label>
        <span>
            <input type="checkbox" name="confirm_return" value="1" @checked(old('confirm_return')) required>
            Tôi xác nhận đang yêu cầu tiếp nhận trả các thiết bị đã nhận.
        </span>
    </label>
    <button class="primary" type="submit">Gửi yêu cầu trả</button>
</form>
@endsection
