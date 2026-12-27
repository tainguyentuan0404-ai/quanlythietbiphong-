@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Yêu cầu trả thiết bị')
@section('content')
<div class="heading">
    <h1>Yêu cầu trả phiếu #{{ $borrowRequest->id }}</h1>
    <a class="button" href="{{ route($borrowingRoutePrefix . 'show', $borrowRequest->id) }}">Quay lại phiếu</a>
</div>

<section class="panel">
    <h2>Thông tin phiếu và người mượn</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Mã phiếu</span><strong>#{{ $borrowRequest->id }}</strong></div>
        <div><span class="detail-label">Người mượn</span><strong @class(['borrower-name-staff' => ($borrowRequest->borrower_role_code ?? null) === 'staff'])>{{ $borrowRequest->borrower_name }}</strong></div>
        <div><span class="detail-label">Hạn trả</span><strong>{{ \App\Support\LocalTime::format($borrowRequest->due_at) }}</strong></div>
        <div><span class="detail-label">Trạng thái</span><strong>Đang mượn</strong></div>
    </div>
</section>

<section class="panel">
    <h2>Danh sách thiết bị đã nhận</h2>
    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr><th>Mã thiết bị</th><th>Thiết bị</th><th>Phòng / vị trí</th><th class="num">Số lượng đã nhận</th><th>Tình trạng lúc giao</th></tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td data-label="Mã thiết bị" class="code">{{ $item->code }}</td>
                        <td data-label="Thiết bị">{{ $item->equipment_name }}</td>
                        <td data-label="Phòng / vị trí">{{ $item->room_name }} / {{ $item->location_name }}</td>
                        <td data-label="Số lượng đã nhận" class="num">{{ $item->quantity }}</td>
                        <td data-label="Tình trạng lúc giao">{{ $item->condition_at_handover }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<form class="panel borrowing-form return-request-form" method="post" action="{{ route($borrowingRoutePrefix . 'return.store', $borrowRequest->id) }}" onsubmit="return confirm('Gửi yêu cầu tiếp nhận trả thiết bị cho phiếu này?')">
    @csrf
    <label class="return-confirm-check">
        <input type="checkbox" name="confirm_return" value="1" @checked(old('confirm_return')) required>
        <span>Tôi xác nhận đang yêu cầu tiếp nhận trả các thiết bị đã nhận.</span>
    </label>
    <button class="primary return-submit-button" type="submit">Gửi yêu cầu trả</button>
</form>
@endsection
