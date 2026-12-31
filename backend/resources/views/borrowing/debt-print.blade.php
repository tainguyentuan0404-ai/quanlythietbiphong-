@extends('layout')
@section('title', 'Giấy cam kết trả thiết bị')
@section('content')
@include('partials.print-header', ['title' => 'GIẤY CAM KẾT TRẢ THIẾT BỊ', 'code' => 'Phiếu #' . $debt->request_id])
<div class="heading no-print">
    <h1>Giấy cam kết phiếu #{{ $debt->request_id }}</h1>
    <div class="heading-actions">
        <button class="primary" type="button" data-print-report>@include('partials.icon', ['name' => 'printer'])<span>In cam kết</span></button>
        <a class="button" href="{{ route('borrowing.show', $debt->request_id) }}">Quay lại phiếu</a>
    </div>
</div>
<section class="panel">
    <div class="detail-section">
    <div class="detail-grid">
        <div><span class="detail-label">Người mượn</span><strong>{{ $debt->borrower_name }}</strong></div>
        <div><span class="detail-label">Tài khoản</span><strong>{{ $debt->borrower_login }}</strong></div>
        <div><span class="detail-label">Ngày nhận trả</span><strong>{{ \App\Support\LocalTime::format($debt->received_at) }}</strong></div>
        <div><span class="detail-label">Ngày hẹn</span><strong>{{ \Illuminate\Support\Carbon::parse($debt->due_date)->format('d/m/Y') }}</strong></div>
    </div>
    </div>
    <div class="detail-section">
    <h3>Thiết bị còn nợ</h3>
    <div class="scroll">
        <table class="table-cards">
            <thead>
                <tr><th>Mã thiết bị</th><th>Thiết bị</th><th class="num">Đã giao</th><th class="num">Hỏng</th><th class="num">Thiếu</th></tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td data-label="Mã thiết bị" class="code">{{ $item->code }}</td>
                        <td data-label="Thiết bị">{{ $item->name }}</td>
                        <td data-label="Đã giao" class="num">{{ $item->quantity }}</td>
                        <td data-label="Hỏng" class="num">{{ $item->damaged_quantity }}</td>
                        <td data-label="Thiếu" class="num">{{ $item->missing_quantity }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    </div>
    <div class="detail-section">
    <h3>Nội dung cam kết</h3>
    <p>{{ $debt->commitment_note }}</p>
    </div>
</section>
<div class="print-only borrow-sign">
    <div class="report-sign">
        <p>Người mượn</p>
        <p class="report-sign-hint">Ký và ghi rõ họ tên</p>
        <p class="report-sign-name">{{ $debt->borrower_name }}</p>
    </div>
    <div class="report-sign">
        <p>Nhân viên phụ trách</p>
        <p class="report-sign-hint">Ký và ghi rõ họ tên</p>
        <p class="report-sign-name">{{ $debt->receiver_name }}</p>
    </div>
</div>
<script src="/print-report.js?v={{ filemtime(public_path('print-report.js')) }}" defer></script>
@endsection
