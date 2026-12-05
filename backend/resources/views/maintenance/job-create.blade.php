@extends('layout')
@section('title', 'Lập lịch bảo trì')
@section('content')
<div class="heading">
    <div>
        <h1>Lập lịch bảo trì cho báo cáo #{{ $report->id }}</h1>
        <p class="muted">Lập lịch sẽ tiếp nhận báo cáo. Tồn kho chỉ chuyển sang maintenance khi bắt đầu công việc.</p>
    </div>
    <a class="button" href="{{ route('maintenance.reports.show', $report->id) }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại báo cáo</span></a>
</div>

<section class="panel">
    <h2>Thông tin báo cáo hư hỏng</h2>
    <div class="detail-grid">
        <div><span class="detail-label">Thiết bị</span><strong><span class="code">{{ $report->equipment_code }}</span> · {{ $report->equipment_name }}</strong></div>
        <div><span class="detail-label">Số lượng hỏng được báo</span><strong>{{ $report->quantity }}</strong></div>
        <div><span class="detail-label">Đã phân công</span><strong>{{ $report->quantity - $remainingQuantity }}</strong></div>
        <div><span class="detail-label">Còn có thể phân công</span><strong>{{ $remainingQuantity }}</strong></div>
        <div><span class="detail-label">Người báo</span><strong>{{ $report->reporter_name }}</strong></div>
        <div><span class="detail-label">Nguồn báo</span><strong>
            @if($report->return_item_id)
                Dòng trả #{{ $report->return_item_id }}
            @elseif($report->handover_item_id)
                Dòng bàn giao #{{ $report->handover_item_id }}
            @else
                Tồn kho #{{ $report->source_balance_id }}
            @endif
        </strong></div>
        @if($report->request_id)
            <div><span class="detail-label">Phiếu mượn liên quan</span><strong><a href="{{ route('borrowing.show', $report->request_id) }}">#{{ $report->request_id }}</a> · <span @class(['borrower-name-staff' => ($report->borrower_role_code ?? null) === 'staff'])>{{ $report->borrower_name ?? '—' }}</span></strong></div>
        @endif
        @if($source['balance'])
            <div><span class="detail-label">Tồn damaged/blocked tại vị trí</span><strong>{{ $source['balance']->room_name }} / {{ $source['balance']->location_name }} · {{ $source['available'] }} chiếc chưa phân công</strong></div>
        @elseif($source['physical_expected'])
            <div><span class="detail-label">Tồn kho khả dụng để lập lịch</span><strong>Không có thiết bị damaged/blocked chưa phân công tại vị trí nguồn</strong></div>
        @else
            <div><span class="detail-label">Tồn kho</span><strong>Thiết bị đang được mượn; có thể lập kế hoạch nhưng chưa thể bắt đầu bảo trì.</strong></div>
        @endif
    </div>
    <h3>Mô tả sự cố</h3>
    <p>{{ $report->description }}</p>
</section>

<form class="panel borrowing-form" method="post" action="{{ route('maintenance.jobs.store', $report->id) }}">
    @csrf
    <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">

    <h2>Thông tin lịch bảo trì</h2>
    <div class="detail-grid">
        <label for="job-quantity">Số lượng cần bảo trì
            <input id="job-quantity" type="number" name="quantity" min="1" max="{{ $maxSchedulable }}" step="1" value="{{ old('quantity', $maxSchedulable > 0 ? 1 : '') }}" required @disabled($maxSchedulable < 1)>
            <small>Tối đa {{ $maxSchedulable }} chiếc ở thời điểm kiểm tra.</small>
        </label>
        <label for="job-technician">Người phụ trách kỹ thuật
            <select id="job-technician" name="technician_id" required @disabled($maxSchedulable < 1 || $technicians->isEmpty())>
                <option value="">Chọn nhân viên kỹ thuật</option>
                @foreach($technicians as $technician)
                    <option value="{{ $technician->id }}" @selected((string) old('technician_id') === (string) $technician->id)>{{ $technician->full_name }}</option>
                @endforeach
            </select>
        </label>
        <label for="job-planned-at">Thời gian dự kiến
            <input id="job-planned-at" type="datetime-local" name="planned_at" value="{{ old('planned_at') }}" @disabled($maxSchedulable < 1)>
        </label>
    </div>
    @if($technicians->isEmpty())
        <p class="empty-state">Chưa có tài khoản nhân viên đang hoạt động để phân công.</p>
    @elseif($maxSchedulable < 1)
        <p class="empty-state">Không còn số lượng phù hợp để lập lịch từ báo cáo này tại thời điểm hiện tại.</p>
    @endif
    <p class="hint">Lịch mới có trạng thái scheduled. Khi bắt đầu, hệ thống khóa tồn damaged/blocked và chuyển đúng số lượng sang damaged/maintenance; thiết bị chưa được trả về sẽ không bị chuyển tồn kho.</p>
    <div class="borrowing-form-actions">
        <button class="primary" type="submit" @disabled($maxSchedulable < 1 || $technicians->isEmpty())>@include('partials.icon', ['name' => 'wrench-adjustable'])<span>Tiếp nhận và lập lịch</span></button>
        <a class="button" href="{{ route('maintenance.reports.show', $report->id) }}">Hủy</a>
    </div>
</form>
@endsection
